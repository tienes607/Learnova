<?php

use App\Livewire\Instructor\Curriculum;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseGovernance;
use App\Services\CourseSectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('curriculum page enforces feature flag authentication ownership and draft scope', function (): void {
    $course = Course::factory()->create();
    $otherInstructor = User::factory()->instructor()->create();
    $student = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $lockedInstructor = User::factory()->instructor()->locked()->create();

    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.courses.curriculum', $course))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.courses.curriculum', $course))->assertUnauthorized();
    $this->actingAs($student)->get(route('instructor.courses.curriculum', $course))->assertForbidden();
    $this->actingAs($admin)->get(route('instructor.courses.curriculum', $course))->assertForbidden();
    $this->actingAs($lockedInstructor)
        ->get(route('instructor.courses.curriculum', $course))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
    $this->assertGuest();
    $this->actingAs($otherInstructor)->get(route('instructor.courses.curriculum', $course))->assertNotFound();

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.create'))
        ->assertOk()
        ->assertDontSee(route('instructor.courses.curriculum', $course));

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.edit', $course))
        ->assertOk()
        ->assertSee(route('instructor.courses.curriculum', $course));

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.curriculum', $course))
        ->assertOk()
        ->assertSee('Nội dung & bài học')
        ->assertSee('Chưa có chương học nào')
        ->assertSee(route('instructor.courses.edit', $course));

    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.curriculum', $course))
        ->assertForbidden();
});

test('instructors can correct a rejected submission and send a new revision without losing feedback', function (): void {
    $course = Course::factory()->free()->create();
    $section = Section::factory()->for($course)->create(['title' => 'Chương cũ']);
    Lesson::factory()->for($section)->create();
    Section::factory()->for($course)->create(['order_index' => 2, 'archived_at' => now()]);
    $service = app(CourseGovernance::class);
    $original = $service->submit($course->instructor, $course, 1);
    $this->actingAs($course->instructor)->get(route('instructor.courses.edit', $course))->assertForbidden();
    $service->reject(User::factory()->admin()->create(), $course, '  Sửa tên chương.  ', $original);
    $this->get(route('instructor.courses.edit', $course))->assertSee('Sửa tên chương.');

    Livewire::test(Curriculum::class, ['course' => $course])
        ->assertSee('Sửa tên chương.')
        ->call('submitForReview')->assertHasErrors('submission')
        ->call('openEditSectionModal', $section->id)->set('sectionTitle', 'Chương đã chỉnh sửa')
        ->call('saveSection')->call('submitForReview')->assertRedirectToRoute('instructor.courses.index');

    $next = $course->pendingSubmission()->firstOrFail();
    expect($next->revision->version_no)->toBe(2)
        ->and($next->revision->source_edit_version)->toBe(2)
        ->and($next->revision->content_snapshot['sections'])->toHaveCount(1)
        ->and($next->revision->content_snapshot['sections'][0]['title'])->toBe('Chương đã chỉnh sửa');
    expect($original->revision->content_snapshot['sections'][0]['title'])->toBe('Chương cũ');
    $this->assertDatabaseHas('course_submissions', ['id' => $original->id, 'status' => 'rejected', 'reason' => 'Sửa tên chương.']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'course.rejected', 'submission_id' => $original->id, 'reason' => 'Sửa tên chương.']);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'draft', 'published_revision_id' => null]);
});

test('edits and a rejected update leave the approved course available to students', function (): void {
    $course = Course::factory()->create(['title' => 'Phiên bản công khai']);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $admin = User::factory()->admin()->create();
    $service = app(CourseGovernance::class);
    $original = $service->submit($course->instructor, $course, 1);
    $service->approve($admin, $course, $original);

    $this->actingAs($course->instructor)->get(route('instructor.courses.index'))
        ->assertSee(route('instructor.courses.edit', $course));
    $this->put(route('instructor.courses.update', $course), [
        'title' => 'Bản chỉnh sửa chưa công khai', 'category_id' => $course->category_id,
        'price' => '499000', 'content_version' => 1,
    ])->assertRedirectToRoute('instructor.courses.edit', $course);
    Livewire::test(Curriculum::class, ['course' => $course])
        ->call('submitForReview')->assertRedirectToRoute('instructor.courses.index');
    $update = $course->pendingSubmission()->firstOrFail();
    $this->get(route('catalog.courses.show', $course->slug))
        ->assertSee('Phiên bản công khai')->assertDontSee('Bản chỉnh sửa chưa công khai');

    $service->reject($admin, $course, 'Cần sửa mô tả.', $update);

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'published', 'published_revision_id' => $original->revision_id]);
    $this->get(route('instructor.courses.curriculum', $course))->assertSee('Cần sửa mô tả.');
});

test('submission rejects stale edits, unsaved ordering and attempts by another instructor', function (): void {
    $course = Course::factory()->create();
    $first = Section::factory()->for($course)->create(['order_index' => 1]);
    Lesson::factory()->for($first)->create();
    Lesson::factory()->for(Section::factory()->for($course)->state(['order_index' => 2]))->create();
    $component = Livewire::actingAs($course->instructor)->test(Curriculum::class, ['course' => $course]);

    $component->call('moveSection', $first->id, 'down')->call('submitForReview')->assertHasErrors('submission');
    $stale = Livewire::test(Curriculum::class, ['course' => $course]);
    $course->forceFill(['content_version' => 2])->save();
    $stale->call('submitForReview')->assertHasErrors('submission');
    expect(fn () => app(CourseGovernance::class)->submit(User::factory()->instructor()->create(), $course, 2))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseMissing('course_revisions', ['course_id' => $course->id]);
    $this->assertDatabaseMissing('course_submissions', ['course_id' => $course->id]);
    $this->assertDatabaseMissing('audit_logs', ['course_id' => $course->id]);
});

test('instructor can create and rename sections without colliding with archived order indexes', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    Section::factory()->for($course)->create([
        'title' => 'Chương đầu tiên',
        'order_index' => 1,
    ]);
    Section::factory()->for($course)->create([
        'title' => 'Chương đã lưu trữ',
        'order_index' => 2,
        'archived_at' => now(),
    ]);

    $component = Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course])
        ->assertSee('Chương đầu tiên')
        ->assertDontSee('Chương đã lưu trữ')
        ->call('openCreateSectionModal')
        ->set('sectionTitle', '   ')
        ->call('saveSection')
        ->assertHasErrors(['sectionTitle' => 'required'])
        ->set('sectionTitle', str_repeat('a', 256))
        ->call('saveSection')
        ->assertHasErrors(['sectionTitle' => 'max'])
        ->set('sectionTitle', '  Chương mới hợp lệ  ')
        ->call('saveSection')
        ->assertHasNoErrors()
        ->assertSet('showSectionModal', false)
        ->assertSee('Chương mới hợp lệ');

    $created = Section::query()
        ->where('course_id', $course->id)
        ->where('title', 'Chương mới hợp lệ')
        ->sole();

    expect($created->order_index)->toBe(3);
    expect($course->fresh()->content_version)->toBe(2);
    expect($course->revisions()->count())->toBe(0);

    $component
        ->call('openEditSectionModal', $created->id)
        ->assertSet('sectionTitle', 'Chương mới hợp lệ')
        ->set('sectionTitle', 'Chương đã đổi tên')
        ->call('saveSection')
        ->assertHasNoErrors()
        ->assertSee('Chương đã đổi tên');

    expect($created->fresh()->title)->toBe('Chương đã đổi tên');
    expect($course->fresh()->content_version)->toBe(3);
});

test('archiving a section preserves database history and archives only active child lessons', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    $section = Section::factory()->for($course)->create([
        'title' => 'Chương cần lưu trữ',
        'order_index' => 1,
    ]);

    $activeLesson = Lesson::factory()->for($section)->create([
        'title' => 'Bài học đang hoạt động',
        'order_index' => 1,
    ]);
    $alreadyArchivedLesson = Lesson::factory()->for($section)->create([
        'title' => 'Bài học đã lưu trữ trước đó',
        'order_index' => 2,
        'archived_at' => now()->subDay(),
    ]);

    $asset = new LessonAsset;
    $asset->forceFill([
        'lesson_id' => $activeLesson->id,
        'kind' => 'document',
        'storage_disk' => 'local',
        'object_key' => 'lesson-assets/1/sample.pdf',
        'original_name' => 'sample.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => 1024,
        'sha256' => str_repeat('a', 64),
        'order_index' => 1,
    ])->saveOrFail();

    Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course])
        ->assertSee('Bài học đang hoạt động')
        ->assertSee('PDF đính kèm')
        ->call('openArchiveModal', $section->id)
        ->assertSet('showArchiveModal', true)
        ->assertSet('archivingLessonCount', 1)
        ->assertSee('Xóa chương và 1 bài học?')
        ->call('confirmArchiveSection')
        ->assertSet('showArchiveModal', false)
        ->assertDontSee('Chương cần lưu trữ')
        ->assertSee('Chưa có chương học nào');

    expect($section->fresh()->archived_at)->not->toBeNull();
    expect($activeLesson->fresh()->archived_at)->not->toBeNull();
    expect($alreadyArchivedLesson->fresh()->archived_at)->not->toBeNull();
    $this->assertDatabaseHas('sections', ['id' => $section->id]);
    $this->assertDatabaseHas('lessons', ['id' => $activeLesson->id]);
    $this->assertDatabaseHas('lesson_assets', ['id' => $asset->id]);
    expect($course->fresh()->content_version)->toBe(2);
});

test('reordering sections works via keyboard buttons and drag order even with archived sections interleaved', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    $first = Section::factory()->for($course)->create(['title' => 'Chương A', 'order_index' => 1]);
    $archived = Section::factory()->for($course)->create(['title' => 'Chương ẩn', 'order_index' => 2, 'archived_at' => now()]);
    $second = Section::factory()->for($course)->create(['title' => 'Chương B', 'order_index' => 3]);
    $third = Section::factory()->for($course)->create(['title' => 'Chương C', 'order_index' => 4]);

    $lesson = Lesson::factory()->for($first)->create(['title' => 'Bài học giữ nguyên', 'order_index' => 1]);

    Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course])
        ->call('moveSection', $third->id, 'up')
        ->assertSet('sectionOrder', [$first->id, $third->id, $second->id])
        ->assertSet('orderDirty', true)
        ->call('applyDragOrder', [$third->id, $second->id, $first->id])
        ->assertSet('sectionOrder', [$third->id, $second->id, $first->id])
        ->call('saveOrder')
        ->assertSet('orderDirty', false)
        ->assertSee('Thứ tự mới đã được lưu. Bài học và tài liệu đính kèm được giữ nguyên.');

    $orderedTitles = Section::query()
        ->where('course_id', $course->id)
        ->whereNull('archived_at')
        ->orderBy('order_index')
        ->pluck('title')
        ->all();

    expect($orderedTitles)->toBe(['Chương C', 'Chương B', 'Chương A']);
    expect($archived->fresh()->order_index)->toBe(2);
    expect($lesson->fresh()->section_id)->toBe($first->id);
    expect($course->fresh()->content_version)->toBe(2);
});

test('cross-course section ids archived ids and mid-session lockouts are strictly rejected', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    $section = Section::factory()->for($course)->create(['title' => 'Chương hợp lệ', 'order_index' => 1]);
    $archivedSection = Section::factory()->for($course)->create(['title' => 'Chương archived', 'order_index' => 2, 'archived_at' => now()]);

    $otherCourse = Course::factory()->create();
    $otherSection = Section::factory()->for($otherCourse)->create(['title' => 'Chương khóa khác', 'order_index' => 1]);

    $service = app(CourseSectionService::class);

    expect(fn () => $service->rename($course->instructor, $course, $otherSection->id, 'Hack', 1))
        ->toThrow(NotFoundHttpException::class);

    expect(fn () => $service->archive($course->instructor, $course, $otherSection->id, 1))
        ->toThrow(NotFoundHttpException::class);

    expect(fn () => $service->reorder($course->instructor, $course, [$otherSection->id], 1))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->reorder($course->instructor, $course, [$section->id, $archivedSection->id], 1))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->reorder($course->instructor, $course, [$section->id, $section->id], 1))
        ->toThrow(ValidationException::class);

    Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course])
        ->call('openEditSectionModal', $otherSection->id)
        ->assertStatus(404);

    $component = Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course]);

    $course->instructor->forceFill(['status' => 'locked'])->saveOrFail();

    $component
        ->call('openCreateSectionModal')
        ->assertForbidden();
});

test('stale content version shows conflict alert instead of silently overwriting concurrent edits', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    $first = Section::factory()->for($course)->create(['title' => 'Chương 1', 'order_index' => 1]);
    $second = Section::factory()->for($course)->create(['title' => 'Chương 2', 'order_index' => 2]);

    $component = Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course]);

    // Simulate another tab modifying the course and bumping content_version.
    $course->forceFill(['content_version' => 2])->saveOrFail();

    $component
        ->call('moveSection', $second->id, 'up')
        ->call('saveOrder')
        ->assertSee('Nội dung khóa học đã thay đổi ở phiên khác');

    $orderedIds = Section::query()
        ->where('course_id', $course->id)
        ->whereNull('archived_at')
        ->orderBy('order_index')
        ->pluck('id')
        ->all();

    expect($orderedIds)->toBe([$first->id, $second->id]);
});

test('curriculum page executes a constant number of queries without n plus one', function (): void {
    $course = Course::factory()->create();

    for ($i = 1; $i <= 2; $i++) {
        $section = Section::factory()->for($course)->create(['order_index' => $i]);
        Lesson::factory()->for($section)->create(['order_index' => 1]);
        Lesson::factory()->for($section)->create(['order_index' => 2]);
    }

    $instructor = $course->instructor;

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($instructor)->get(route('instructor.courses.curriculum', $course))->assertOk();
    $queriesForTwoSections = count(DB::getQueryLog());

    for ($i = 3; $i <= 5; $i++) {
        $section = Section::factory()->for($course)->create(['order_index' => $i]);
        Lesson::factory()->for($section)->create(['order_index' => 1]);
        Lesson::factory()->for($section)->create(['order_index' => 2]);
    }

    DB::flushQueryLog();
    $this->actingAs($instructor)->get(route('instructor.courses.curriculum', $course))->assertOk();
    $queriesForFiveSections = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesForFiveSections)->toBe($queriesForTwoSections);
});
