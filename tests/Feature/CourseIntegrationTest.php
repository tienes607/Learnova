<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseGovernance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\LearningFixture;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['course-basic.enabled' => true]);
});

test('end-to-end integration: instructor submits video course, admin approves, student learns with Range 206 and manual completion, admin revokes access', function (): void {
    Notification::fake();
    Storage::fake('local');

    $instructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();

    // 1. Instructor authors a draft course with a video + PDF lesson
    $course = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa học Tích hợp Toàn hệ thống',
        'price' => '0',
        'sale_price' => null,
        'status' => 'draft',
        'content_version' => 2,
    ]);
    $section = Section::factory()->for($course)->create(['title' => 'Chương 1', 'order_index' => 1]);
    $lesson = Lesson::factory()->for($section)->create([
        'course_id' => $course->id,
        'title' => 'Bài 1: Video tích hợp',
        'content' => 'Mô tả bài học tích hợp.',
        'media_type' => 'video',
        'duration' => 15,
        'order_index' => 1,
    ]);

    $videoKey = 'lesson-assets/'.$course->id.'/video/'.Str::lower(Str::random(40)).'.mp4';
    $videoBytes = LearningFixture::sampleMp4Bytes(2048);
    $docKey = 'lesson-assets/'.$course->id.'/document/'.Str::lower(Str::random(40)).'.pdf';
    $docBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

    Storage::disk('local')->put($videoKey, $videoBytes);
    Storage::disk('local')->put($docKey, $docBytes);

    $videoAsset = new LessonAsset;
    $videoAsset->forceFill([
        'lesson_id' => $lesson->id,
        'kind' => 'video',
        'storage_disk' => 'local',
        'object_key' => $videoKey,
        'original_name' => 'integration.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => strlen($videoBytes),
        'sha256' => hash('sha256', $videoBytes),
        'order_index' => 1,
    ])->saveOrFail();

    $docAsset = new LessonAsset;
    $docAsset->forceFill([
        'lesson_id' => $lesson->id,
        'kind' => 'document',
        'storage_disk' => 'local',
        'object_key' => $docKey,
        'original_name' => 'handout.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => strlen($docBytes),
        'sha256' => hash('sha256', $docBytes),
        'order_index' => 2,
    ])->saveOrFail();

    // 2. Instructor submits course for review
    $this->actingAs($instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 2])
        ->assertRedirect(route('instructor.courses.publication', $course));

    // 3. Admin approves pending submission via CourseGovernance
    app(CourseGovernance::class)->approve($admin, $course->fresh());
    $course->refresh();

    expect($course->status)->toBe('published')
        ->and($course->published_revision_id)->not->toBeNull();

    $revision = CourseRevision::findOrFail($course->published_revision_id);

    // 4. Public catalog & detail expose published course; unenrolled student cannot access player
    $this->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Khóa học Tích hợp Toàn hệ thống');

    $this->actingAs($student)
        ->get(route('learning.show', $course))
        ->assertForbidden();

    // 5. Grant active access to student (simulating verified free/paid grant)
    $enrollment = new Enrollment;
    $enrollment->forceFill([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $grant = new EnrollmentGrant;
    $grant->forceFill([
        'enrollment_id' => $enrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'e2e-integration-'.$enrollment->id,
        'granted_at' => now(),
        'granted_revision_id' => $revision->id,
    ])->saveOrFail();

    // 6. Student sees course in My Courses, opens player, streams Range 206, downloads PDF, saves progress & completes manually
    $this->actingAs($student)
        ->get(route('learning.index'))
        ->assertOk()
        ->assertSee('Khóa học Tích hợp Toàn hệ thống');

    $this->actingAs($student)
        ->get(route('learning.show', $course))
        ->assertOk()
        ->assertSee('Bài 1: Video tích hợp')
        ->assertDontSee($videoKey, false);

    $media = $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$course, $lesson->id]), [
            'revision_id' => $revision->id,
        ])
        ->assertOk();

    $this->actingAs($student)
        ->get((string) $media->json('url'), ['Range' => 'bytes=0-127'])
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-127/2048');

    $this->actingAs($student)
        ->get(route('learning.lessons.documents.show', [$course, $lesson->id, $docAsset->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($student)
        ->postJson(route('learning.lessons.progress', [$course, $lesson->id]), [
            'revision_id' => $revision->id,
            'position_seconds' => 180,
        ])
        ->assertOk()
        ->assertJsonPath('last_position_seconds', 180)
        ->assertJsonPath('is_completed', false);

    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$course, $lesson->id]), [
            'revision_id' => $revision->id,
            'watched_seconds' => 540,
            'duration_seconds' => 600,
        ])
        ->assertOk()
        ->assertJsonPath('is_completed', true)
        ->assertJsonPath('completion_method', 'manual')
        ->assertJsonPath('progress_percent', 100);

    expect(AuditLog::query()->where('action', 'lesson.completed')->where('enrollment_id', $enrollment->id)->count())->toBe(1);

    // 7. Admin revokes grant -> student is immediately blocked while historical LessonProgress is preserved
    $grant->forceFill([
        'revoked_at' => now(),
        'revoked_by' => $admin->id,
        'revocation_reason' => 'Kiểm thử thu hồi quyền học.',
    ])->saveOrFail();

    $this->actingAs($student)->get(route('learning.show', $course))->assertForbidden();
    $this->actingAs($student)->postJson(route('learning.lessons.media-url', [$course, $lesson->id]), ['revision_id' => $revision->id])->assertForbidden();
    expect(LessonProgress::query()->where('enrollment_id', $enrollment->id)->where('is_completed', true)->exists())->toBeTrue();
});

test('integrated navigation exposes both My Courses and Purchase History for students and links Instructor Studio with Finance Panel', function (): void {
    $student = User::factory()->create();
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($student)
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('learning.index'), false)
        ->assertSee(route('orders.index'), false);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Số dư &amp; doanh thu', false)
        ->assertSee(route('instructor.revenue.index'), false);

    $this->actingAs($instructor)
        ->get(route('filament.instructor.pages.instructor-revenue-overview'))
        ->assertRedirect(route('instructor.courses.index'));

    $this->actingAs($instructor)
        ->get(route('instructor.revenue.index'))
        ->assertOk()
        ->assertSee(route('instructor.courses.index'), false);
});
