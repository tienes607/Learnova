<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LearningFixture;

uses(DatabaseTransactions::class);

test('guest is redirected to login for learning pages and rejected with 401 for JSON endpoints', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo();

    $this->get(route('learning.index'))->assertRedirect(route('login'));
    $this->get(route('learning.show', $fx['course']))->assertRedirect(route('login'));
    $this->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]))->assertRedirect(route('login'));
    $this->get(route('learning.lessons.documents.show', [$fx['course'], $fx['videoLesson']->id, $fx['documentAsset']->id]))->assertRedirect(route('login'));

    $this->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
        'position_seconds' => 30,
    ])->assertUnauthorized();

    $this->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
    ])->assertUnauthorized();

    $this->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
    ])->assertUnauthorized();
});

test('unenrolled student is denied with 403 across all learning and media endpoints', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('learning.show', $fx['course']))->assertForbidden();
    $this->actingAs($stranger)->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]))->assertForbidden();
    $this->actingAs($stranger)->get(route('learning.lessons.documents.show', [$fx['course'], $fx['videoLesson']->id, $fx['documentAsset']->id]))->assertForbidden();
    $this->actingAs($stranger)->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
        'position_seconds' => 10,
    ])->assertForbidden();
    $this->actingAs($stranger)->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
    ])->assertForbidden();
    $this->actingAs($stranger)->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
    ])->assertForbidden();
});

test('student with revoked grant is denied access even after previously having access', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo();
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student, revoked: true);

    $this->actingAs($student)->get(route('learning.show', $fx['course']))->assertForbidden();
    $this->actingAs($student)->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
    ])->assertForbidden();
    $this->actingAs($student)->postJson(route('learning.lessons.progress', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
        'position_seconds' => 40,
    ])->assertForbidden();
    $this->actingAs($student)->postJson(route('learning.lessons.complete', [$fx['course'], $fx['videoLesson']->id]), [
        'revision_id' => $fx['revision']->id,
    ])->assertForbidden();
});

test('locked user is blocked by EnsureUserIsActive middleware even with an active grant', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo();
    $lockedStudent = User::factory()->create(['status' => 'locked']);
    LearningFixture::grantAccess($fx['course'], $lockedStudent);

    $this->actingAs($lockedStudent)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertForbidden();
});

test('blocked course denies enrolled learners while unpublished course preserves active learner access', function (): void {
    Storage::fake('local');
    $student = User::factory()->create();

    $admin = User::factory()->admin()->create();
    $blockedFx = LearningFixture::publishedCourseWithVideo('local', true, [
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Vi phạm bản quyền nội dung trong kiểm thử.',
    ]);
    LearningFixture::grantAccess($blockedFx['course'], $student);
    $this->actingAs($student)->get(route('learning.show', $blockedFx['course']))->assertForbidden();

    $unpublishedFx = LearningFixture::publishedCourseWithVideo('local', true, ['final_status' => 'unpublished']);
    LearningFixture::grantAccess($unpublishedFx['course'], $student);
    $this->actingAs($student)
        ->get(route('learning.show', $unpublishedFx['course']))
        ->assertOk()
        ->assertSee('ngừng nhận đăng ký mới');
});

test('draft course without published revision returns 404 to learners', function (): void {
    $draftCourse = Course::factory()->create(['status' => 'draft', 'published_revision_id' => null]);
    $student = User::factory()->create();

    $this->actingAs($student)->get(route('learning.show', $draftCourse))->assertNotFound();
});

test('entitlement is independent of user role per OD-11', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo();

    $adminWithoutGrant = User::factory()->admin()->create();
    $this->actingAs($adminWithoutGrant)->get(route('learning.show', $fx['course']))->assertForbidden();

    $instructorWithGrant = User::factory()->instructor()->create();
    LearningFixture::grantAccess($fx['course'], $instructorWithGrant);
    $this->actingAs($instructorWithGrant)->get(route('learning.show', $fx['course']))->assertOk();
});

test('IDOR protection blocks accessing lessons or assets belonging to another course', function (): void {
    Storage::fake('local');
    $courseA = LearningFixture::publishedCourseWithVideo();
    $courseB = LearningFixture::publishedCourseWithVideo();

    $student = User::factory()->create();
    LearningFixture::grantAccess($courseA['course'], $student);
    LearningFixture::grantAccess($courseB['course'], $student);

    // Swap Course B's lesson ID into Course A's URL
    $this->actingAs($student)
        ->get(route('learning.lessons.show', [$courseA['course'], $courseB['videoLesson']->id]))
        ->assertNotFound();

    $this->actingAs($student)
        ->postJson(route('learning.lessons.progress', [$courseA['course'], $courseB['videoLesson']->id]), [
            'revision_id' => $courseA['revision']->id,
            'position_seconds' => 20,
        ])
        ->assertNotFound();

    $this->actingAs($student)
        ->postJson(route('learning.lessons.complete', [$courseA['course'], $courseB['videoLesson']->id]), [
            'revision_id' => $courseA['revision']->id,
        ])
        ->assertNotFound();

    // Swap Course B's document asset ID into Course A's lesson URL
    $this->actingAs($student)
        ->get(route('learning.lessons.documents.show', [$courseA['course'], $courseA['videoLesson']->id, $courseB['documentAsset']->id]))
        ->assertNotFound();
});

test('instructor preview lesson asset route supports Range 206 for owner and returns 404 for another instructor', function (): void {
    config()->set('course-basic.enabled', true);
    Storage::fake('local');

    $course = Course::factory()->create(['status' => 'draft', 'published_revision_id' => null]);
    $section = Section::factory()->for($course)->create(['order_index' => 1]);
    $lesson = Lesson::factory()->for($section)->create(['course_id' => $course->id, 'media_type' => 'video', 'order_index' => 1]);

    $key = 'lesson-assets/'.$course->id.'/video/'.str_repeat('b', 40).'.mp4';
    $bytes = LearningFixture::sampleMp4Bytes(1024);
    Storage::disk('local')->put($key, $bytes);

    $asset = new LessonAsset;
    $asset->forceFill([
        'lesson_id' => $lesson->id,
        'kind' => 'video',
        'storage_disk' => 'local',
        'object_key' => $key,
        'original_name' => 'preview.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => strlen($bytes),
        'sha256' => hash('sha256', $bytes),
        'order_index' => 1,
    ])->saveOrFail();

    $ownerResponse = $this->actingAs($course->instructor)
        ->withHeader('Range', 'bytes=0-127')
        ->get(route('instructor.courses.lessons.assets.show', [$course, $lesson, $asset]));

    $ownerResponse->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-127/1024')
        ->assertHeader('Accept-Ranges', 'bytes');

    $otherInstructor = User::factory()->instructor()->create();
    $this->actingAs($otherInstructor)
        ->get(route('instructor.courses.lessons.assets.show', [$course, $lesson, $asset]))
        ->assertNotFound();
});
