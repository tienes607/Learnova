<?php

use App\Filament\Pages\EnrollmentStats;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('reviewers and enrolled learners can only open media from their authorized revision', function (): void {
    $this->withoutVite();
    $disk = Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    $course = Course::factory()->create();
    $video = 'lesson-assets/'.$course->id.'/video/'.str_repeat('v', 40).'.mp4';
    $document = 'lesson-assets/'.$course->id.'/document/'.str_repeat('d', 40).'.pdf';
    $disk->put($video, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 256));
    $disk->put($document, "%PDF-1.4\n%%EOF");
    $hash = hash('sha256', 'demo');
    $disk->put('demo/learnova-v2/'.$hash.'.txt', 'demo');
    $revision = CourseRevision::factory()->for($course)->create(['content_snapshot' => [
        'sections' => [['section_id' => '1', 'title' => 'Nội dung riêng', 'lessons' => [[
            'lesson_id' => '1', 'title' => 'Bài đầu', 'content' => '<script>danger()</script>',
            'assets' => [
                ['asset_id' => '1', 'kind' => 'video', 'storage_disk' => 'local', 'original_name' => 'lesson.mp4', 'object_key' => $video],
                ['asset_id' => '2', 'kind' => 'document', 'storage_disk' => 'local', 'original_name' => 'note.pdf', 'object_key' => $document],
                ['asset_id' => '4', 'kind' => 'document', 'storage_disk' => 'local', 'sha256' => $hash, 'object_key' => 'demo/learnova-v2/'.$hash.'.txt'],
            ],
        ]]]],
    ]]);
    $course->submissions()->forceCreate(['revision_id' => $revision->id, 'submitted_by' => $course->instructor_id, 'submitted_at' => now(), 'status' => 'pending']);
    $preview = route('revisions.preview', $revision);
    $asset = route('revisions.asset', [$revision, 1]);
    $learn = route('learning.show', $course);
    $this->get($asset)->assertRedirectToRoute('login');
    $this->actingAs($student)->get($preview)->assertNotFound();
    $this->get($asset)->assertNotFound();
    $this->actingAs($admin)->get($preview)->assertOk()->assertSee($asset)->assertSee('note.pdf')
        ->assertDontSee($video)->assertDontSee('<script>danger()', false);
    $this->get($asset)->assertOk()->assertHeader('Content-Type', 'video/mp4');
    $this->get($asset, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertHeader('Content-Length', '8');
    $this->get(route('revisions.asset', [$revision, 4]))->assertStreamedContent('demo');
    $this->get(route('revisions.asset', [$revision, 2]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('revisions.asset', [$revision, 3]))->assertNotFound();

    $course->submissions()->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
    $course->forceFill(['status' => 'unpublished', 'published_revision_id' => $revision->id])->save();
    $enrollment = $student->enrollments()->forceCreate(['course_id' => $course->id, 'enrolled_at' => now()]);
    $grant = $enrollment->grant()->forceCreate(['source' => 'free', 'source_key' => 'free-'.$enrollment->id,
        'granted_at' => now(), 'granted_revision_id' => $revision->id]);
    $this->actingAs($student)->get($learn)->assertOk()->assertSee('Nội dung riêng');
    $this->get(route('catalog.courses.show', $course))->assertRedirect($learn);
    $this->get($asset)->assertOk();
    $grant->forceFill(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revocation_reason' => 'Thu hồi'])->save();
    $this->get($learn)->assertForbidden();
    $this->get(route('catalog.courses.show', $course))->assertNotFound();
    $this->get($asset)->assertNotFound();
});

/** @return array{User, Course, CourseRevision, Lesson, Lesson} */
function courseWithGrantedLesson(): array
{
    $student = User::factory()->create();
    $course = Course::factory()->free()->create();
    $section = Section::factory()->for($course)->create();
    $lesson = Lesson::factory()->for($section)->create();
    $newLesson = Lesson::factory()->for($section)->create(['order_index' => 2]);
    $revision = CourseRevision::factory()->for($course)->create(['content_snapshot' => [
        'sections' => [['title' => 'Chương đầu', 'lessons' => [
            ['title' => 'Bài được cấp', 'lesson_id' => (string) $lesson->id],
        ]]],
    ]]);
    $latest = CourseRevision::factory()->for($course)->create(['content_snapshot' => [
        'sections' => [['title' => 'Chương mới', 'lessons' => [
            ['title' => 'Bài mới', 'lesson_id' => (string) $newLesson->id],
        ]]],
    ]]);
    $course->forceFill(['status' => 'published', 'published_revision_id' => $latest->id])->save();
    $enrollment = $student->enrollments()->forceCreate(['course_id' => $course->id, 'enrolled_at' => now()]);
    $enrollment->grant()->forceCreate(['source' => 'free', 'source_key' => 'free-'.$enrollment->id,
        'granted_at' => now(), 'granted_revision_id' => $revision->id]);

    return [$student, $course, $revision, $lesson, $newLesson];
}

test('manual completion stays visible on the granted version but does not count toward a replacement lesson', function (): void {
    $this->withoutVite();
    $this->travelTo('2026-12-14 09:00:00');
    [$student, $course, $revision, $lesson] = courseWithGrantedLesson();
    $enrollment = $student->enrollments()->sole();
    $learn = route('courses.learn', $course);
    $complete = route('courses.lessons.complete', [$course, $lesson]);
    $this->actingAs($student)->get($learn)->assertSee('0/1 bài · 0%')->assertSee('Đánh dấu hoàn thành')
        ->assertSee($complete)->assertDontSee('Bài mới');
    $this->assertDatabaseMissing('lesson_progress', ['enrollment_id' => $enrollment->id]);
    $this->travel(1)->minute();

    $this->post($complete, ['completion_method' => 'automatic', 'completed_revision_id' => $course->published_revision_id])
        ->assertRedirect($learn.'#lesson-'.$lesson->id);
    $this->travel(1)->minute();
    $this->post($complete)->assertRedirect($learn.'#lesson-'.$lesson->id);

    $this->get($learn)->assertSee('1/1 bài · 100%')->assertSee('Đã hoàn thành')->assertDontSee('Đánh dấu hoàn thành');
    $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'started_at' => '2026-12-14 09:00:00']);
    $this->assertDatabaseHas('lesson_progress', [
        'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id, 'is_completed' => true,
        'completed_revision_id' => $revision->id, 'completion_method' => 'manual',
        'completed_at' => '2026-12-14 09:01:00', 'last_revision_id' => $revision->id,
    ]);
    Livewire::actingAs(User::factory()->admin()->create())->test(EnrollmentStats::class)
        ->assertTableColumnStateSet('completion', '0/1 bài · 0%', $enrollment)
        ->mountAction(TestAction::make('view')->table($enrollment))
        ->assertMountedActionModalSee(['Tiến độ theo bản đã cấp', '1/1 bài · 100%', 'Bài mới', 'Chưa hoàn thành']);
});

test('completing an in-progress lesson preserves playback position and records a missing start time', function (): void {
    $this->travelTo('2026-12-14 09:00:00');
    [$student, $course, $revision, $lesson] = courseWithGrantedLesson();
    $enrollment = $student->enrollments()->sole();
    $progress = $enrollment->progress()->forceCreate([
        'lesson_id' => $lesson->id, 'last_revision_id' => $revision->id, 'last_position_seconds' => 42,
        'last_accessed_at' => now(),
    ]);

    $this->actingAs($student)->post(route('courses.lessons.complete', [$course, $lesson]))
        ->assertRedirect(route('courses.learn', $course).'#lesson-'.$lesson->id);

    $this->assertDatabaseHas('lesson_progress', ['id' => $progress->id, 'last_position_seconds' => 42, 'is_completed' => true]);
    $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'started_at' => '2026-12-14 09:00:00']);
});

test('completion requires an active grant for that learner, course and snapshot lesson', function (): void {
    [$student, $course, $revision, $lesson, $newLesson] = courseWithGrantedLesson();
    $enrollment = $student->enrollments()->sole();
    $complete = route('courses.lessons.complete', [$course, $lesson]);
    $admin = User::factory()->admin()->create();

    $this->post($complete)->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create())->post($complete)->assertNotFound();
    $this->actingAs($student)->post(route('courses.lessons.complete', [$course, $newLesson]))->assertNotFound();
    $this->post(route('courses.lessons.complete', [$course, Lesson::factory()->create()]))->assertNotFound();
    $enrollment->grant->forceFill(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revocation_reason' => 'Thu hồi'])->save();
    $this->post($complete)->assertNotFound();

    $this->assertDatabaseMissing('lesson_progress', ['enrollment_id' => $enrollment->id]);
    $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'started_at' => null]);
});
