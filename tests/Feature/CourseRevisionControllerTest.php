<?php

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;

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
