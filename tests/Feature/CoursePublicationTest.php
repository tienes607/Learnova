<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseGovernance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['course-basic.enabled' => true]);
});

function createSubmittableDraftCourse(?User $instructor = null): array
{
    Storage::fake('lesson_assets_s3');

    $course = Course::factory()->create([
        'instructor_id' => $instructor?->id ?? User::factory()->instructor()->create()->id,
        'title' => 'Laravel Thực Chiến Cho Người Mới',
        'price' => '499000',
        'sale_price' => '399000',
        'status' => 'draft',
        'content_version' => 3,
    ]);

    $section = Section::factory()->for($course)->create([
        'title' => 'Chương 1: Khởi động',
        'order_index' => 1,
    ]);

    $videoLesson = Lesson::factory()->for($section)->create([
        'course_id' => $course->id,
        'title' => 'Bài 1: Cài đặt Docker',
        'content' => 'Hướng dẫn chi tiết cài đặt môi trường.',
        'media_type' => 'video',
        'duration' => 12,
        'order_index' => 1,
    ]);

    $videoKey = 'lesson-assets/'.$course->id.'/video/'.Str::lower(Str::random(40)).'.mp4';
    $videoBytes = str_repeat('v', 4096);
    Storage::disk('lesson_assets_s3')->put($videoKey, $videoBytes);

    $videoAsset = new LessonAsset;
    $videoAsset->forceFill([
        'lesson_id' => $videoLesson->id,
        'kind' => 'video',
        'storage_disk' => 'lesson_assets_s3',
        'object_key' => $videoKey,
        'original_name' => 'docker-setup.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => strlen($videoBytes),
        'sha256' => hash('sha256', $videoBytes),
        'order_index' => 1,
    ])->saveOrFail();

    $textLesson = Lesson::factory()->for($section)->create([
        'course_id' => $course->id,
        'title' => 'Bài 2: Tổng kết kiến thức',
        'content' => 'Tóm tắt toàn bộ quy trình cài đặt.',
        'media_type' => 'text',
        'duration' => 5,
        'order_index' => 2,
    ]);

    return [
        'course' => $course->fresh('instructor'),
        'section' => $section,
        'videoLesson' => $videoLesson,
        'textLesson' => $textLesson,
        'videoAsset' => $videoAsset,
    ];
}

test('publication page and submit enforce authentication, role, and ownership boundaries', function (): void {
    $fx = createSubmittableDraftCourse();
    $course = $fx['course'];

    // Guest -> 401 by EnsureCourseInstructor middleware
    $this->get(route('instructor.courses.publication', $course))->assertUnauthorized();
    $this->post(route('instructor.courses.submit', $course), ['content_version' => 3])->assertUnauthorized();

    // Student & Admin -> 403
    $student = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($student)->get(route('instructor.courses.publication', $course))->assertForbidden();
    $this->actingAs($admin)->post(route('instructor.courses.submit', $course), ['content_version' => 3])->assertForbidden();

    // Another instructor -> 404 (no existence leakage)
    $otherInstructor = User::factory()->instructor()->create();
    $this->actingAs($otherInstructor)->get(route('instructor.courses.publication', $course))->assertNotFound();
    $this->actingAs($otherInstructor)->post(route('instructor.courses.submit', $course), ['content_version' => 3])->assertNotFound();
});

test('preflight blocks submitting a course missing sections, lessons, video file, or text content', function (): void {
    $course = Course::factory()->create([
        'status' => 'draft',
        'content_version' => 1,
    ]);

    // 0 sections -> preflight fails and submit returns validation error
    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.publication', $course))
        ->assertOk()
        ->assertSee('Cần tạo ít nhất 1 chương học');

    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 1])
        ->assertSessionHasErrors('publication');

    expect(CourseSubmission::query()->where('course_id', $course->id)->count())->toBe(0);

    // Add a section with an empty text lesson -> still blocked
    $section = Section::factory()->for($course)->create(['title' => 'Chương trống', 'order_index' => 1]);
    Lesson::factory()->for($section)->create([
        'course_id' => $course->id,
        'title' => 'Bài đọc chưa có chữ',
        'media_type' => 'text',
        'content' => '   ',
        'order_index' => 1,
    ]);

    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 1])
        ->assertSessionHasErrors('publication');
});

test('submitting a ready course creates immutable CourseRevision, pending CourseSubmission, and AuditLog without altering courses.status', function (): void {
    $fx = createSubmittableDraftCourse();
    $course = $fx['course'];

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.publication', $course))
        ->assertOk()
        ->assertSee('Sẵn sàng chia sẻ kiến thức?')
        ->assertSee('Gửi duyệt')
        ->assertSee('2 bài học có nội dung và thời lượng');

    // Stale content_version rejected with 409
    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 1])
        ->assertStatus(409);

    // Valid submit
    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 3])
        ->assertRedirect(route('instructor.courses.publication', $course))
        ->assertSessionHas('status');

    $course->refresh();
    expect($course->status)->toBe('draft')
        ->and($course->published_revision_id)->toBeNull();

    $revision = CourseRevision::query()->where('course_id', $course->id)->sole();
    expect($revision->version_no)->toBe(1)
        ->and($revision->source_edit_version)->toBe(3)
        ->and(strlen($revision->snapshot_hash))->toBe(64)
        ->and($revision->content_snapshot['sections'])->toHaveCount(1)
        ->and($revision->content_snapshot['sections'][0]['lessons'])->toHaveCount(2);

    $submission = CourseSubmission::query()->where('course_id', $course->id)->sole();
    expect($submission->status)->toBe('pending')
        ->and($submission->revision_id)->toBe($revision->id)
        ->and($submission->submitted_by)->toBe($course->instructor_id)
        ->and($submission->reviewed_by)->toBeNull();

    $audit = AuditLog::query()
        ->where('action', 'course.submitted')
        ->where('submission_id', $submission->id)
        ->sole();
    expect($audit->course_id)->toBe($course->id)
        ->and($audit->revision_id)->toBe($revision->id);

    // Duplicate pending submission is blocked (403 by Policy)
    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 3])
        ->assertForbidden();

    // Publication screen shows Pending status and Về danh sách
    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.publication', $course))
        ->assertOk()
        ->assertSee('Chờ duyệt')
        ->assertSee('Về danh sách')
        ->assertSee('v1');
});

test('an unchanged rejected course cannot be resubmitted even after a version bump', function (): void {
    Notification::fake();
    $course = createSubmittableDraftCourse()['course'];
    $submit = route('instructor.courses.submit', $course);
    $message = 'Vui lòng cập nhật nội dung khóa học trước khi gửi duyệt lại.';

    $this->actingAs($course->instructor)->post($submit, ['content_version' => 3])->assertSessionHasNoErrors();
    app(CourseGovernance::class)->reject(User::factory()->admin()->create(), $course->fresh(), 'Bổ sung bài tập.');
    $course->increment('content_version');

    $this->get(route('instructor.courses.publication', $course))
        ->assertOk()
        ->assertViewHas('publication', fn (array $data): bool => ! $data['can_submit'])
        ->assertSeeText($message);
    $this->post($submit, ['content_version' => 4])
        ->assertSessionHasErrors(['publication' => $message]);

    expect($course->submissions()->sole()->status)->toBe('rejected')
        ->and($course->revisions()->count())->toBe(1)
        ->and(AuditLog::query()->where('course_id', $course->id)->where('action', 'course.submitted')->count())->toBe(1);
});

test('full lifecycle: instructor submits, admin rejects with reason, instructor resubmits v2, admin approves to published', function (): void {
    Notification::fake();

    $fx = createSubmittableDraftCourse();
    $course = $fx['course'];
    $admin = User::factory()->admin()->create();
    $governance = app(CourseGovernance::class);

    // 1. Instructor submits v1
    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course), ['content_version' => 3])
        ->assertRedirect(route('instructor.courses.publication', $course));

    // 2. Admin rejects v1 with reason
    $governance->reject($admin, $course->fresh(), 'Bổ sung bài tập cho bài 2.');

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.publication', $course->fresh()))
        ->assertOk()
        ->assertSee('Bị từ chối')
        ->assertSee('Bổ sung bài tập cho bài 2.')
        ->assertSee('Gửi duyệt lại');

    // 3. Instructor resubmits -> creates NEW revision v2 (respects uq_course_submissions_1)
    $fx['textLesson']->forceFill(['content' => 'Bài tập thực hành cài đặt Docker trên máy cá nhân.'])->saveOrFail();
    $course->increment('content_version');
    $this->get(route('instructor.courses.publication', $course))
        ->assertViewHas('publication', fn (array $data): bool => $data['can_submit']);
    $this->actingAs($course->instructor)
        ->post(route('instructor.courses.submit', $course->fresh()), ['content_version' => 4])
        ->assertRedirect(route('instructor.courses.publication', $course));

    $revisions = CourseRevision::query()->where('course_id', $course->id)->orderBy('version_no')->get();
    expect($revisions->pluck('version_no')->all())->toBe([1, 2]);

    // 4. Admin approves v2 -> course becomes published pointing to v2
    $governance->approve($admin, $course->fresh());

    $published = $course->fresh();
    expect($published->status)->toBe('published')
        ->and($published->published_revision_id)->toBe($revisions[1]->id);

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.publication', $published))
        ->assertOk()
        ->assertSee('Đã xuất bản')
        ->assertSee('Xem trang công khai')
        ->assertSee('v2');
});

test('blocked course allows instructor to inspect publication status read-only but forbids submission', function (): void {
    $fx = createSubmittableDraftCourse();
    $admin = User::factory()->admin()->create();
    $fx['course']->forceFill([
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Vi phạm bản quyền tài liệu.',
    ])->saveOrFail();

    $this->actingAs($fx['course']->instructor)
        ->get(route('instructor.courses.publication', $fx['course']))
        ->assertOk()
        ->assertSee('Vi phạm bản quyền tài liệu.');

    $this->actingAs($fx['course']->instructor)
        ->post(route('instructor.courses.submit', $fx['course']), ['content_version' => 3])
        ->assertForbidden();
});

test('publication and lesson pages show one page heading and linked parent breadcrumbs', function (): void {
    ['course' => $course, 'textLesson' => $lesson] = createSubmittableDraftCourse();
    $this->actingAs($course->instructor);

    $publication = $this->get(route('instructor.courses.publication', $course))->assertOk()->getContent();
    expect(substr_count($publication, '<h1'))->toBe(1)
        ->and($publication)->toMatch('/<a\s+href="'.preg_quote(route('instructor.courses.index'), '/').'"[^>]*>\s*Khóa học của tôi\s*<\/a>/u');

    $curriculumLink = '/<a\s+href="'.preg_quote(route('instructor.courses.curriculum', $course), '/').'"[^>]*>\s*Nội dung &amp; bài học\s*<\/a>/u';
    foreach (['edit', 'preview'] as $page) {
        expect($this->get(route("instructor.courses.lessons.{$page}", [$course, $lesson]))->assertOk()->getContent())->toMatch($curriculumLink);
    }
});
