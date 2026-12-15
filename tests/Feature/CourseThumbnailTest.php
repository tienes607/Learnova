<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use App\Services\CourseBasicService;
use App\Services\CourseThumbnailStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config([
        'course-basic.enabled' => true,
        'course-basic.thumbnail_disk' => 'course_thumbnails_s3',
        'course-basic.thumbnail_delivery' => 'stream',
    ]);
});

test('configured s3 thumbnail disk stores managed keys streams privately and preserves old thumbnails on replacement', function (): void {
    Storage::fake('course_thumbnails_s3');
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $this->actingAs($instructor)->post(route('instructor.courses.store'), [
        'title' => 'Khóa học S3',
        'category_id' => $category->id,
        'price' => '499000',
        'thumbnail' => UploadedFile::fake()->image('cover.png'),
    ])->assertRedirect();

    $course = Course::where('instructor_id', $instructor->id)->sole();
    $firstPath = $course->thumbnail;

    expect($firstPath)->toBeString();
    expect(CourseThumbnailStorage::isManagedPath($firstPath))->toBeTrue();
    Storage::disk('course_thumbnails_s3')->assertExists($firstPath);

    $this->get(route('instructor.courses.thumbnail', $course))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->put(route('instructor.courses.update', $course), [
        'title' => 'Khóa học S3 đã thay ảnh',
        'category_id' => $category->id,
        'price' => '499000',
        'content_version' => $course->content_version,
        'thumbnail' => UploadedFile::fake()->image('replacement.png'),
    ])->assertRedirect(route('instructor.courses.edit', $course));

    $course->refresh();
    expect($course->thumbnail)->not->toBe($firstPath);
    expect(CourseThumbnailStorage::isManagedPath($course->thumbnail))->toBeTrue();
    Storage::disk('course_thumbnails_s3')->assertExists([$firstPath, $course->thumbnail]);

    $this->get(route('instructor.courses.thumbnail', $course))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
});

test('stale update cleans up only the new upload on course_thumbnails_s3 and keeps the committed thumbnail', function (): void {
    Storage::fake('course_thumbnails_s3');
    $course = Course::factory()->create();
    $existingPath = app(CourseThumbnailStorage::class)->store(
        UploadedFile::fake()->image('existing.png'),
        (int) $course->instructor_id,
    );
    $course->thumbnail = $existingPath;
    $course->content_version = 2;
    $course->saveOrFail();

    $this->actingAs($course->instructor)->put(route('instructor.courses.update', $course), [
        'title' => 'Tab cũ',
        'category_id' => $course->category_id,
        'price' => '500000',
        'content_version' => 1,
        'thumbnail' => UploadedFile::fake()->image('stale.png'),
    ])->assertConflict();

    expect($course->fresh()->thumbnail)->toBe($existingPath);
    Storage::disk('course_thumbnails_s3')->assertExists($existingPath);
    expect(Storage::disk('course_thumbnails_s3')->allFiles())->toBe([$existingPath]);
});

test('cleanup failure reports the cleanup error without masking the original save exception', function (): void {
    Exceptions::fake();
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $managedPath = 'course-thumbnails/'.$instructor->id.'/'.str_repeat('a', 40).'.png';

    $storage = Mockery::mock(CourseThumbnailStorage::class);
    $storage->shouldReceive('store')->once()->andReturn($managedPath);
    $storage->shouldReceive('deleteNewUpload')
        ->once()
        ->with($managedPath)
        ->andThrow(new RuntimeException('Cleanup disk unavailable'));

    $service = new CourseBasicService($storage);
    $event = 'eloquent.creating: '.AuditLog::class;
    Event::listen($event, function (): never {
        throw new RuntimeException('Original audit failure');
    });

    try {
        expect(fn () => $service->save(
            $instructor,
            [
                'title' => 'Lỗi lưu và lỗi dọn',
                'category_id' => $category->id,
                'price' => '0',
            ],
            UploadedFile::fake()->image('cover.png'),
        ))->toThrow(RuntimeException::class, 'Original audit failure');
    } finally {
        Event::forget($event);
    }

    $this->assertDatabaseMissing('courses', ['instructor_id' => $instructor->id]);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Cleanup disk unavailable');
});

test('reference lookup failure during cleanup reports error and does not delete the newly uploaded file', function (): void {
    Exceptions::fake();
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $managedPath = 'course-thumbnails/'.$instructor->id.'/'.str_repeat('b', 40).'.png';

    $storage = Mockery::mock(CourseThumbnailStorage::class);
    $storage->shouldReceive('store')->once()->andReturn($managedPath);
    $storage->shouldNotReceive('deleteNewUpload');

    $service = new CourseBasicService($storage);
    $event = 'eloquent.creating: '.AuditLog::class;
    $failReferenceLookup = true;

    Event::listen($event, function (): never {
        throw new RuntimeException('Audit write failed');
    });

    DB::beforeExecuting(function (string $query) use (&$failReferenceLookup): void {
        if ($failReferenceLookup && str_contains($query, 'exists(') && str_contains($query, '`courses`')) {
            throw new RuntimeException('Reference lookup failed');
        }
    });

    try {
        expect(fn () => $service->save(
            $instructor,
            [
                'title' => 'Lỗi kiểm tham chiếu',
                'category_id' => $category->id,
                'price' => '0',
            ],
            UploadedFile::fake()->image('cover.png'),
        ))->toThrow(RuntimeException::class, 'Audit write failed');
    } finally {
        $failReferenceLookup = false;
        Event::forget($event);
    }

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Reference lookup failed');
});

test('unauthorized or out-of-scope thumbnail requests never touch thumbnail storage', function (): void {
    $storage = Mockery::mock(CourseThumbnailStorage::class);
    $storage->shouldNotReceive('stream');
    $storage->shouldNotReceive('temporaryUrl');
    $this->app->instance(CourseThumbnailStorage::class, $storage);

    $course = Course::factory()->create([
        'thumbnail' => 'course-thumbnails/1/'.str_repeat('c', 40).'.png',
    ]);
    $otherInstructor = User::factory()->instructor()->create();
    $lockedInstructor = User::factory()->instructor()->locked()->create();
    $student = User::factory()->create();

    $this->get(route('instructor.courses.thumbnail', $course))->assertUnauthorized();
    $this->actingAs($student)->get(route('instructor.courses.thumbnail', $course))->assertForbidden();
    $this->actingAs($lockedInstructor)
        ->get(route('instructor.courses.thumbnail', $course))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
    $this->assertGuest();
    $this->actingAs($otherInstructor)->get(route('instructor.courses.thumbnail', $course))->assertNotFound();

    $deletedCourse = Course::factory()->for($course->instructor, 'instructor')->create([
        'thumbnail' => 'course-thumbnails/1/'.str_repeat('d', 40).'.png',
    ]);
    $deletedCourse->delete();
    $this->actingAs($course->instructor)->get(route('instructor.courses.thumbnail', $deletedCourse))->assertNotFound();

    $withoutThumbnail = Course::factory()->for($course->instructor, 'instructor')->create(['thumbnail' => null]);
    $this->actingAs($course->instructor)->get(route('instructor.courses.thumbnail', $withoutThumbnail))->assertNotFound();
});

test('thumbnail storage validates managed keys mime types instructor identity and signed url ttl', function (): void {
    Storage::fake('course_thumbnails_s3');
    $storage = app(CourseThumbnailStorage::class);

    $validPath = 'course-thumbnails/12/'.str_repeat('A', 40).'.webp';
    expect(CourseThumbnailStorage::isManagedPath($validPath))->toBeTrue();
    expect(CourseThumbnailStorage::isManagedPath('course-thumbnails/0/'.str_repeat('a', 40).'.png'))->toBeFalse();
    expect(CourseThumbnailStorage::isManagedPath('course-thumbnails/_m1-check/test.png'))->toBeFalse();
    expect(CourseThumbnailStorage::isManagedPath('course-thumbnails/12/../'.str_repeat('a', 40).'.png'))->toBeFalse();
    expect(CourseThumbnailStorage::isManagedPath('https://example.test/cover.png'))->toBeFalse();
    expect(CourseThumbnailStorage::isManagedPath('course-thumbnails/12/'.str_repeat('a', 40).'.svg'))->toBeFalse();

    expect(fn () => $storage->store(UploadedFile::fake()->image('cover.png'), 0))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $storage->deleteNewUpload('course-thumbnails/_m1-check/test.png'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $storage->stream($validPath))
        ->toThrow(NotFoundHttpException::class);

    Storage::disk('course_thumbnails_s3')->put($validPath, "%PDF-1.4\n%fake-pdf");
    expect(fn () => $storage->stream($validPath))
        ->toThrow(NotFoundHttpException::class);

    expect(fn () => $storage->temporaryUrl($validPath, 0))
        ->toThrow(InvalidArgumentException::class);

    $mockDisk = Mockery::mock(FilesystemAdapter::class);
    $mockDisk->shouldReceive('exists')->once()->with($validPath)->andReturn(true);
    $mockDisk->shouldReceive('mimeType')->once()->with($validPath)->andReturn('image/webp');
    $mockDisk->shouldReceive('temporaryUrl')
        ->once()
        ->with(
            $validPath,
            Mockery::type(DateTimeInterface::class),
            [
                'ResponseContentType' => 'image/webp',
                'ResponseCacheControl' => 'private, no-store',
            ],
        )
        ->andReturn('https://s3.example.test/signed');

    Storage::shouldReceive('disk')
        ->with('course_thumbnails_s3')
        ->andReturn($mockDisk);

    expect($storage->temporaryUrl($validPath, 60))->toBe('https://s3.example.test/signed');
});

test('thumbnail storage returns 503 and logs safely when storage backend throws during read', function (): void {
    $validPath = 'course-thumbnails/12/'.str_repeat('e', 40).'.png';
    $mockDisk = Mockery::mock(FilesystemAdapter::class);
    $mockDisk->shouldReceive('exists')->once()->with($validPath)->andThrow(new RuntimeException('Simulated S3 credential error'));

    Storage::shouldReceive('disk')
        ->with('course_thumbnails_s3')
        ->andReturn($mockDisk);

    try {
        app(CourseThumbnailStorage::class)->stream($validPath);
        $this->fail('Expected 503 HttpException was not thrown.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(503);
    }
});
