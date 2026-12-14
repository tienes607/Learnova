<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\LessonProgress;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LearningFixture;

uses(DatabaseTransactions::class);

test('opening a lesson records enrollments.started_at once and resumes saved playback position', function (): void {
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 08:00:00', 'UTC'));

    try {
        $fx = LearningFixture::publishedCourseWithVideo('local');
        $student = User::factory()->create();
        $enrollment = LearningFixture::grantAccess($fx['course'], $student);
        expect($enrollment->started_at)->toBeNull();

        $this->actingAs($student)
            ->get(route('learning.show', $fx['course']))
            ->assertOk()
            ->assertSee('data-initial-position="0"', false);

        $enrollment->refresh();
        $firstStartedAt = $enrollment->started_at;
        expect($firstStartedAt)->not->toBeNull();

        // Save position at 325 seconds
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 08:05:00', 'UTC'));
        $this->actingAs($student)
            ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
                'revision_id' => $fx['revision']->id,
                'position_seconds' => 325,
            ])
            ->assertOk()
            ->assertJsonPath('last_position_seconds', 325)
            ->assertJsonPath('is_completed', false);

        // Revisiting lesson resumes from 325s and preserves original started_at
        $this->actingAs($student)
            ->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]))
            ->assertOk()
            ->assertSee('data-initial-position="325"', false);

        $enrollment->refresh();
        expect($enrollment->started_at?->toIso8601String())->toBe($firstStartedAt?->toIso8601String());
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('seeking to end of video or sending repeated progress heartbeats never auto-completes lesson', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    $enrollment = LearningFixture::grantAccess($fx['course'], $student);

    foreach ([120, 600, 1080, 1080] as $position) {
        $this->actingAs($student)
            ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
                'revision_id' => $fx['revision']->id,
                'position_seconds' => $position,
            ])
            ->assertOk()
            ->assertJsonPath('is_completed', false);
    }

    $progress = LessonProgress::query()
        ->where('enrollment_id', $enrollment->id)
        ->where('lesson_id', $fx['videoLesson']->id)
        ->first();

    expect($progress)->not->toBeNull()
        ->and($progress->last_position_seconds)->toBe(1080)
        ->and($progress->is_completed)->toBeFalse()
        ->and($progress->completed_at)->toBeNull()
        ->and($progress->completion_method)->toBeNull();
});

test('invalid progress payloads are rejected with 422 validation errors', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    $this->actingAs($student)
        ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
            'position_seconds' => -10,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['position_seconds']);

    $this->actingAs($student)
        ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
            'position_seconds' => 100000,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['position_seconds']);

    $this->actingAs($student)
        ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
            'position_seconds' => 50,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['revision_id']);
});

test('manual lesson completion sets manual method, writes AuditLog once, preserves completed_at on retries and heartbeats', function (): void {
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 09:00:00', 'UTC'));

    try {
        $fx = LearningFixture::publishedCourseWithVideo('local');
        $student = User::factory()->create();
        $enrollment = LearningFixture::grantAccess($fx['course'], $student);

        // First manual completion after reaching 90% -> 1 / 2 = 50%
        $first = $this->actingAs($student)
            ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
                'revision_id' => $fx['revision']->id,
                'watched_seconds' => 540,
                'duration_seconds' => 600,
            ]);

        $first->assertOk()
            ->assertJsonPath('is_completed', true)
            ->assertJsonPath('completion_method', 'manual')
            ->assertJsonPath('completed_lessons', 1)
            ->assertJsonPath('total_lessons', 2)
            ->assertJsonPath('progress_percent', 50);

        $initialCompletedAt = (string) $first->json('completed_at');

        // Duplicate completion from second tab 10 minutes later -> idempotent completed_at & single AuditLog
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 09:10:00', 'UTC'));
        $second = $this->actingAs($student)
            ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
                'revision_id' => $fx['revision']->id,
            ]);

        $second->assertOk()
            ->assertJsonPath('completed_at', $initialCompletedAt)
            ->assertJsonPath('progress_percent', 50);

        $auditCount = AuditLog::query()
            ->where('action', 'lesson.completed')
            ->where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $fx['videoLesson']->id)
            ->count();

        expect($auditCount)->toBe(1);

        // Subsequent heartbeat from another tab updates position WITHOUT altering completion state
        $this->actingAs($student)
            ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
                'revision_id' => $fx['revision']->id,
                'position_seconds' => 45,
            ])
            ->assertOk()
            ->assertJsonPath('last_position_seconds', 45)
            ->assertJsonPath('is_completed', true);

        $progress = LessonProgress::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $fx['videoLesson']->id)
            ->firstOrFail();

        expect($progress->is_completed)->toBeTrue()
            ->and($progress->completion_method)->toBe('manual')
            ->and($progress->completed_at?->toIso8601String())->toBe($initialCompletedAt)
            ->and($progress->last_position_seconds)->toBe(45);
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('video lesson completion requires watching at least 90% or reaching video end, while text lessons complete immediately', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    $enrollment = LearningFixture::grantAccess($fx['course'], $student);

    // Video lesson page renders disabled complete button with 90% requirement
    $this->actingAs($student)
        ->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]))
        ->assertOk()
        ->assertSee('data-requires-video-watch="true"', false)
        ->assertSee('Xem tối thiểu 90% video để hoàn thành');

    // Text lesson page does not require video watch threshold
    $this->actingAs($student)
        ->get(route('learning.lessons.show', [$fx['course'], $fx['textLesson']->id]))
        ->assertOk()
        ->assertSee('data-requires-video-watch="false"', false)
        ->assertDontSee('Xem tối thiểu 90% video để hoàn thành');

    // Missing watch progress on video lesson is rejected with 422 without modifying DB
    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['watched_seconds']);

    // Below 90% (539 / 600 = 89.83%) is rejected with 422 without modifying DB
    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
            'watched_seconds' => 539,
            'duration_seconds' => 600,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['watched_seconds']);

    expect(LessonProgress::query()->where('enrollment_id', $enrollment->id)->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'lesson.completed')->where('enrollment_id', $enrollment->id)->count())->toBe(0);

    // Text lesson completes immediately without watch metrics
    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['textLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertOk()
        ->assertJsonPath('is_completed', true)
        ->assertJsonPath('completed_lessons', 1)
        ->assertJsonPath('progress_percent', 50);

    // Video ended auto-completion completes the video lesson even if no prior heartbeat was saved
    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
            'watched_seconds' => 600,
            'duration_seconds' => 600,
            'video_ended' => true,
        ])
        ->assertOk()
        ->assertJsonPath('is_completed', true)
        ->assertJsonPath('completion_method', 'manual')
        ->assertJsonPath('completed_lessons', 2)
        ->assertJsonPath('progress_percent', 100);

    $videoProgress = LessonProgress::query()
        ->where('enrollment_id', $enrollment->id)
        ->where('lesson_id', $fx['videoLesson']->id)
        ->firstOrFail();

    expect($videoProgress->is_completed)->toBeTrue()
        ->and($videoProgress->last_position_seconds)->toBe(600);

    // Draft course thumbnail must not produce a broken /learn/{slug}/thumbnail link on My Courses when revision thumbnail is null
    $fx['course']->forceFill([
        'thumbnail' => 'course-thumbnails/1/'.str_repeat('a', 40).'.png',
    ])->saveOrFail();

    $this->actingAs($student)
        ->get(route('learning.index'))
        ->assertOk()
        ->assertDontSee(route('learning.courses.thumbnail', $fx['course']), false);
});

test('stale revision_id is rejected with 409 on both progress and complete without modifying DB', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    $enrollment = LearningFixture::grantAccess($fx['course'], $student);

    $v2 = CourseRevision::factory()->for($fx['course'])->create([
        'version_no' => 2,
        'source_edit_version' => 2,
        'title' => 'Khóa học bản v2',
        'category_id' => $fx['course']->category_id,
        'content_snapshot' => $fx['revision']->content_snapshot,
    ]);
    $fx['course']->forceFill(['published_revision_id' => $v2->id])->saveOrFail();

    $this->actingAs($student)
        ->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
            'position_seconds' => 200,
        ])
        ->assertStatus(409)
        ->assertJsonPath('current_revision_id', $v2->id);

    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertStatus(409)
        ->assertJsonPath('current_revision_id', $v2->id);

    expect(LessonProgress::query()->where('enrollment_id', $enrollment->id)->count())->toBe(0);
});

test('learner sees published snapshot content and not unapproved draft edits, and zero-lesson snapshot avoids division by zero', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    // Modify draft lesson directly after publish — learner MUST still see snapshot title & content
    $fx['videoLesson']->forceFill([
        'title' => 'TIÊU ĐỀ NHÁP CHƯA DUYỆT',
        'content' => 'NỘI DUNG NHÁP BÍ MẬT',
    ])->saveOrFail();

    $this->actingAs($student)
        ->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]))
        ->assertOk()
        ->assertSee('Bài 1: Giới thiệu kiến trúc')
        ->assertDontSee('TIÊU ĐỀ NHÁP CHƯA DUYỆT')
        ->assertDontSee('NỘI DUNG NHÁP BÍ MẬT');

    // Zero-lesson published revision
    $emptyCourse = Course::factory()->create(['status' => 'draft']);
    $emptyRevision = CourseRevision::factory()->for($emptyCourse)->create([
        'version_no' => 1,
        'source_edit_version' => 1,
        'title' => 'Khóa học rỗng kiểm thử chia 0',
        'category_id' => $emptyCourse->category_id,
        'content_snapshot' => ['schema_version' => 1, 'sections' => []],
    ]);
    $emptyCourse->forceFill([
        'status' => 'published',
        'published_revision_id' => $emptyRevision->id,
        'published_at' => now(),
    ])->saveOrFail();
    LearningFixture::grantAccess($emptyCourse, $student);

    $this->actingAs($student)
        ->get(route('learning.show', $emptyCourse))
        ->assertOk()
        ->assertSee('hiện chưa có bài học nào');
});

test('My Courses lists active grants, excludes revoked grants, filters status, activates course detail CTA, and avoids N+1 queries', function (): void {
    Storage::fake('local');
    $student = User::factory()->create();

    $activeFx = LearningFixture::publishedCourseWithVideo('local', true, ['published_title' => 'Khóa đang học Active']);
    $completedFx = LearningFixture::publishedCourseWithVideo('local', true, ['published_title' => 'Khóa đã hoàn thành']);
    $revokedFx = LearningFixture::publishedCourseWithVideo('local', true, ['published_title' => 'Khóa đã bị thu hồi']);

    LearningFixture::grantAccess($activeFx['course'], $student);
    LearningFixture::grantAccess($completedFx['course'], $student);
    LearningFixture::grantAccess($revokedFx['course'], $student, revoked: true);

    // Complete all 2 lessons of completedFx
    $this->actingAs($student)->postJson(route('learning.lessons.complete', [$completedFx['course'], $completedFx['videoLesson']->id]), [
        'revision_id' => $completedFx['revision']->id,
        'watched_seconds' => 540,
        'duration_seconds' => 600,
    ])->assertOk();
    $this->actingAs($student)->postJson(route('learning.lessons.complete', [$completedFx['course'], $completedFx['textLesson']->id]), [
        'revision_id' => $completedFx['revision']->id,
    ])->assertOk();

    // Verify bounded query count on /my-courses (anti N+1)
    DB::enableQueryLog();
    DB::flushQueryLog();
    $myCoursesPage = $this->actingAs($student)->get(route('learning.index'));
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $myCoursesPage->assertOk()
        ->assertSee('Khóa đang học Active')
        ->assertSee('Khóa đã hoàn thành')
        ->assertDontSee('Khóa đã bị thu hồi');

    expect($queryCount)->toBeLessThanOrEqual(12);

    // Filter completed
    $this->actingAs($student)
        ->get(route('learning.index', ['status' => 'completed']))
        ->assertOk()
        ->assertSee('Khóa đã hoàn thành')
        ->assertDontSee('Khóa đang học Active');

    // Filter in_progress
    $this->actingAs($student)
        ->get(route('learning.index', ['status' => 'in_progress']))
        ->assertOk()
        ->assertSee('Khóa đang học Active')
        ->assertDontSee('Khóa đã hoàn thành');

    // Course detail page links directly to /learn/{slug}
    $this->actingAs($student)
        ->get(route('catalog.courses.show', $activeFx['course']))
        ->assertOk()
        ->assertSee(route('learning.show', $activeFx['course']), false)
        ->assertSee('Vào học ngay');
});
