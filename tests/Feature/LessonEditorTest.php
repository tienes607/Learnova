<?php

use App\Livewire\Instructor\Curriculum;
use App\Livewire\Instructor\LessonEditor;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseLessonService;
use App\Services\LessonAssetStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

function fakeMp4File(string $name = 'bai-giang.mp4'): UploadedFile
{
    $mp4Header = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

    return UploadedFile::fake()->createWithContent($name, $mp4Header.str_repeat("\x00", 256));
}

function fakePdfFile(string $name = 'tai-lieu.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
}

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config([
        'course-basic.enabled' => true,
        'course-basic.lesson_asset_disk' => 'local',
        'course-basic.lesson_video_max_kb' => 512000,
        'course-basic.lesson_document_max_kb' => 20480,
    ]);
});

test('lesson editor preview and private asset routes enforce feature flag auth ownership and course scoping', function (): void {
    Storage::fake('local');
    $course = Course::factory()->create();
    $section = Section::factory()->for($course)->create(['order_index' => 1]);
    $lesson = Lesson::factory()->for($section)->create(['order_index' => 1]);

    $otherCourse = Course::factory()->create();
    $otherSection = Section::factory()->for($otherCourse)->create(['order_index' => 1]);
    $otherLesson = Lesson::factory()->for($otherSection)->create(['order_index' => 1]);

    $meta = app(LessonAssetStorage::class)->store(fakePdfFile(), (int) $course->id, 'document');
    $asset = new LessonAsset;
    $asset->forceFill(array_merge($meta, [
        'lesson_id' => $lesson->id,
        'kind' => 'document',
        'order_index' => 1,
    ]))->saveOrFail();

    $student = User::factory()->create();
    $lockedInstructor = User::factory()->instructor()->locked()->create();

    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.courses.lessons.create', [$course, $section]))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.courses.lessons.create', [$course, $section]))->assertUnauthorized();
    $this->actingAs($student)->get(route('instructor.courses.lessons.edit', [$course, $lesson]))->assertForbidden();
    $this->actingAs($lockedInstructor)
        ->get(route('instructor.courses.lessons.preview', [$course, $lesson]))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
    $this->assertGuest();
    $this->actingAs($otherCourse->instructor)->get(route('instructor.courses.lessons.edit', [$course, $lesson]))->assertNotFound();
    $this->actingAs($otherCourse->instructor)->get(route('instructor.courses.lessons.assets.show', [$course, $lesson, $asset]))->assertNotFound();

    // Cross-course section / lesson mismatch must return 404 even for course owner.
    $this->actingAs($course->instructor)->get(route('instructor.courses.lessons.create', [$course, $otherSection]))->assertNotFound();
    $this->actingAs($course->instructor)->get(route('instructor.courses.lessons.edit', [$course, $otherLesson]))->assertNotFound();

    // Owner accesses create, edit, preview, and private asset cleanly.
    $this->actingAs($course->instructor)->get(route('instructor.courses.lessons.create', [$course, $section]))->assertOk();
    $this->actingAs($course->instructor)->get(route('instructor.courses.lessons.edit', [$course, $lesson]))->assertOk();
    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.lessons.preview', [$course, $lesson]))
        ->assertOk()
        ->assertSee('tai-lieu.pdf');
    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.lessons.assets.show', [$course, $lesson, $asset]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Published course stays outside Course Basic editor scope.
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $this->actingAs($course->instructor)->get(route('instructor.courses.lessons.edit', [$course, $lesson]))->assertForbidden();
});

test('instructor creates lessons with private video and pdf on s3 disk and validates mime and section ownership', function (): void {
    config(['course-basic.lesson_asset_disk' => 'lesson_assets_s3']);
    Storage::fake('lesson_assets_s3');

    $course = Course::factory()->create(['content_version' => 1]);
    $section = Section::factory()->for($course)->create(['order_index' => 1]);
    Lesson::factory()->for($section)->create(['order_index' => 1, 'archived_at' => now()]);

    $otherCourse = Course::factory()->create();
    $otherSection = Section::factory()->for($otherCourse)->create(['order_index' => 1]);

    // Validation failures: empty title, negative duration, wrong section, invalid file types.
    Livewire::actingAs($course->instructor)
        ->test(LessonEditor::class, ['course' => $course, 'section' => $section])
        ->set('title', '   ')
        ->set('duration', '-5')
        ->set('sectionId', $otherSection->id)
        ->set('videoUpload', UploadedFile::fake()->create('malware.exe', 10, 'application/octet-stream'))
        ->set('documentUpload', UploadedFile::fake()->create('sheet.txt', 10, 'text/plain'))
        ->call('save')
        ->assertHasErrors(['title', 'duration', 'sectionId', 'videoUpload', 'documentUpload']);

    // Valid creation with MP4 + PDF on private S3 disk.
    $component = Livewire::actingAs($course->instructor)
        ->test(LessonEditor::class, ['course' => $course, 'section' => $section])
        ->set('title', 'Bài học video S3 đầu tiên')
        ->set('duration', '15')
        ->set('content', 'Nội dung hướng dẫn thực hành.')
        ->set('videoUpload', fakeMp4File('intro.mp4'))
        ->set('documentUpload', fakePdfFile('slides.pdf'))
        ->call('save')
        ->assertHasNoErrors();

    $lesson = Lesson::query()
        ->where('course_id', $course->id)
        ->where('title', 'Bài học video S3 đầu tiên')
        ->sole();

    $component->assertRedirect(route('instructor.courses.curriculum', $course));

    expect($lesson->order_index)->toBe(2);
    expect($lesson->media_type)->toBe('video');
    expect($lesson->duration)->toBe(15);
    expect($course->fresh()->content_version)->toBe(2);

    $assets = $lesson->assets()->orderBy('order_index')->get();
    expect($assets)->toHaveCount(2);

    $videoAsset = $assets->firstWhere('kind', 'video');
    $documentAsset = $assets->firstWhere('kind', 'document');

    expect($videoAsset->storage_disk)->toBe('lesson_assets_s3');
    expect(LessonAssetStorage::isManagedPath($videoAsset->object_key))->toBeTrue();
    expect(strlen($videoAsset->sha256))->toBe(64);
    Storage::disk('lesson_assets_s3')->assertExists($videoAsset->object_key);

    expect($documentAsset->storage_disk)->toBe('lesson_assets_s3');
    expect(LessonAssetStorage::isManagedPath($documentAsset->object_key))->toBeTrue();
    Storage::disk('lesson_assets_s3')->assertExists($documentAsset->object_key);

    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.lessons.assets.show', [$course, $lesson, $videoAsset]))
        ->assertOk()
        ->assertHeader('Content-Type', 'video/mp4')
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('replacing or removing lesson assets archives previous asset rows while preserving committed files on disk', function (): void {
    config(['course-basic.lesson_asset_disk' => 'lesson_assets_s3']);
    Storage::fake('lesson_assets_s3');

    $course = Course::factory()->create(['content_version' => 1]);
    $sectionA = Section::factory()->for($course)->create(['title' => 'Chương A', 'order_index' => 1]);
    $sectionB = Section::factory()->for($course)->create(['title' => 'Chương B', 'order_index' => 2]);

    $service = app(CourseLessonService::class);
    $lesson = $service->create(
        $course->instructor,
        $course,
        $sectionA->id,
        ['title' => 'Bài gốc', 'duration' => 10, 'content' => 'Mô tả gốc'],
        fakeMp4File('v1.mp4'),
        fakePdfFile('v1.pdf'),
        1,
    );

    $oldVideo = $lesson->assets()->where('kind', 'video')->sole();
    $oldPdf = $lesson->assets()->where('kind', 'document')->sole();

    // Replace both files and move lesson to section B.
    Livewire::actingAs($course->instructor)
        ->test(LessonEditor::class, ['course' => $course->fresh(), 'section' => $sectionA, 'lesson' => $lesson])
        ->set('title', 'Bài đã cập nhật')
        ->set('duration', '20')
        ->set('sectionId', $sectionB->id)
        ->set('videoUpload', fakeMp4File('v2.mp4'))
        ->set('documentUpload', fakePdfFile('v2.pdf'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('instructor.courses.curriculum', $course));

    $lesson->refresh();
    expect($lesson->section_id)->toBe($sectionB->id);
    expect($lesson->title)->toBe('Bài đã cập nhật');
    expect($lesson->media_type)->toBe('video');

    expect($oldVideo->fresh()->archived_at)->not->toBeNull();
    expect($oldPdf->fresh()->archived_at)->not->toBeNull();

    $newVideo = $lesson->assets()->where('kind', 'video')->whereNull('archived_at')->sole();
    $newPdf = $lesson->assets()->where('kind', 'document')->whereNull('archived_at')->sole();

    // Old committed files MUST be preserved alongside new files (MVP §8).
    Storage::disk('lesson_assets_s3')->assertExists([
        $oldVideo->object_key,
        $oldPdf->object_key,
        $newVideo->object_key,
        $newPdf->object_key,
    ]);

    // Archived asset cannot be streamed via active asset route.
    $this->actingAs($course->instructor)
        ->get(route('instructor.courses.lessons.assets.show', [$course, $lesson, $oldVideo]))
        ->assertNotFound();

    // Removing active video converts lesson back to text while keeping video file on disk.
    Livewire::actingAs($course->instructor)
        ->test(LessonEditor::class, ['course' => $course->fresh(), 'section' => $sectionB, 'lesson' => $lesson])
        ->call('markRemoveExistingVideo')
        ->call('save')
        ->assertHasNoErrors();

    expect($lesson->fresh()->media_type)->toBe('text');
    expect($newVideo->fresh()->archived_at)->not->toBeNull();
    Storage::disk('lesson_assets_s3')->assertExists($newVideo->object_key);
});

test('failed database write rolls back lesson and cleans up only newly uploaded uncommitted assets', function (): void {
    Storage::fake('local');
    $course = Course::factory()->create(['content_version' => 1]);
    $section = Section::factory()->for($course)->create(['order_index' => 1]);

    $event = 'eloquent.creating: '.LessonAsset::class;
    Event::listen($event, function (): never {
        throw new RuntimeException('Asset DB failure');
    });

    try {
        expect(fn () => app(CourseLessonService::class)->create(
            $course->instructor,
            $course,
            $section->id,
            ['title' => 'Bài lỗi DB', 'duration' => 5, 'content' => null],
            fakeMp4File('uncommitted.mp4'),
            null,
            1,
        ))->toThrow(RuntimeException::class, 'Asset DB failure');
    } finally {
        Event::forget($event);
    }

    $this->assertDatabaseMissing('lessons', ['course_id' => $course->id, 'title' => 'Bài lỗi DB']);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('archiving a lesson preserves database rows and assets and redirects to curriculum', function (): void {
    Storage::fake('local');
    $course = Course::factory()->create(['content_version' => 1]);
    $section = Section::factory()->for($course)->create(['order_index' => 1]);

    $lesson = app(CourseLessonService::class)->create(
        $course->instructor,
        $course,
        $section->id,
        ['title' => 'Bài học cần xóa', 'duration' => 8, 'content' => 'Nội dung'],
        null,
        fakePdfFile('keep-history.pdf'),
        1,
    );
    $asset = $lesson->assets()->sole();

    Livewire::actingAs($course->instructor)
        ->test(LessonEditor::class, ['course' => $course->fresh(), 'section' => $section, 'lesson' => $lesson])
        ->call('openArchiveModal')
        ->assertSet('showArchiveModal', true)
        ->assertSee('Xóa bài học này?')
        ->call('confirmArchiveLesson')
        ->assertRedirect(route('instructor.courses.curriculum', $course));

    expect($lesson->fresh()->archived_at)->not->toBeNull();
    expect($asset->fresh()->archived_at)->not->toBeNull();
    $this->assertDatabaseHas('lessons', ['id' => $lesson->id]);
    $this->assertDatabaseHas('lesson_assets', ['id' => $asset->id]);
    Storage::disk('local')->assertExists($asset->object_key);
    expect($course->fresh()->content_version)->toBe(3);
});

test('lessons can be reordered inside a section with archived lessons interleaved and rejects cross-section ids', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    $sectionA = Section::factory()->for($course)->create(['order_index' => 1]);
    $sectionB = Section::factory()->for($course)->create(['order_index' => 2]);

    $l1 = Lesson::factory()->for($sectionA)->create(['title' => 'Bài 1', 'order_index' => 1]);
    $archived = Lesson::factory()->for($sectionA)->create(['title' => 'Bài ẩn', 'order_index' => 2, 'archived_at' => now()]);
    $l2 = Lesson::factory()->for($sectionA)->create(['title' => 'Bài 2', 'order_index' => 3]);
    $l3 = Lesson::factory()->for($sectionA)->create(['title' => 'Bài 3', 'order_index' => 4]);
    $otherSectionLesson = Lesson::factory()->for($sectionB)->create(['title' => 'Bài chương B', 'order_index' => 1]);

    // Cross-section ID must be rejected.
    expect(fn () => app(CourseLessonService::class)->reorderInSection(
        $course->instructor,
        $course,
        $sectionA->id,
        [$l1->id, $l2->id, $otherSectionLesson->id],
        1,
    ))->toThrow(ValidationException::class);

    Livewire::actingAs($course->instructor)
        ->test(Curriculum::class, ['course' => $course])
        ->call('moveLesson', $sectionA->id, $l3->id, 'up')
        ->call('moveLesson', $sectionA->id, $l3->id, 'up')
        ->call('saveOrder')
        ->assertSet('orderDirty', false)
        ->assertSee('Thứ tự mới đã được lưu. Bài học và tài liệu đính kèm được giữ nguyên.');

    $orderedTitles = Lesson::query()
        ->where('section_id', $sectionA->id)
        ->whereNull('archived_at')
        ->orderBy('order_index')
        ->pluck('title')
        ->all();

    expect($orderedTitles)->toBe(['Bài 3', 'Bài 1', 'Bài 2']);
    expect($archived->fresh()->order_index)->toBe(2);
    expect($course->fresh()->content_version)->toBe(2);
});

test('stale content version on lesson save shows conflict notice without overwriting database', function (): void {
    $course = Course::factory()->create(['content_version' => 1]);
    $section = Section::factory()->for($course)->create(['order_index' => 1]);
    $lesson = Lesson::factory()->for($section)->create(['title' => 'Tiêu đề gốc', 'order_index' => 1]);

    $component = Livewire::actingAs($course->instructor)
        ->test(LessonEditor::class, ['course' => $course, 'section' => $section, 'lesson' => $lesson]);

    $course->forceFill(['content_version' => 2])->saveOrFail();

    $component
        ->set('title', 'Tiêu đề từ tab cũ')
        ->call('save')
        ->assertSee('Nội dung khóa học đã thay đổi ở phiên khác');

    expect($lesson->fresh()->title)->toBe('Tiêu đề gốc');
});
