<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true, 'course-basic.thumbnail_disk' => 'local']);
});

test('course rollout stays disabled unless explicitly enabled and guests receive 401 when enabled', function (): void {
    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.courses.create'))->assertServiceUnavailable();
    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.courses.create'))->assertUnauthorized();
});

test('create form uses existing layout real routes optional fields and the local upload limit', function (): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create(['name' => 'Thiết kế']);

    $this->actingAs($user)->get(route('instructor.courses.create'))->assertOk()
        ->assertSee('Tạo khóa học mới')->assertSee('Thông tin cơ bản')->assertSee($category->name)
        ->assertSee(route('instructor.courses.store'))->assertSee('multipart/form-data')
        ->assertSee('512 KiB')->assertSee('name="sale_price"', false)
        ->assertSee('name="level"', false)->assertSee('name="_token"', false)
        ->assertDontSee('name="content_version"', false)->assertDontSee('AWS S3');
});

test('edit form escapes content and renders exact integer money without floating point conversion', function (): void {
    $course = Course::factory()->create([
        'title' => '<script>alert(1)</script>', 'description' => '</textarea><script>alert(2)</script>',
        'price' => '99999999999999999', 'sale_price' => '99999999999999998',
    ]);

    $this->actingAs($course->instructor)->get(route('instructor.courses.edit', $course))->assertOk()
        ->assertSee('value="99999999999999999"', false)->assertSee('value="99999999999999998"', false)
        ->assertSee('name="content_version" value="1"', false)
        ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('</textarea><script>alert(2)</script>', false);
});

test('instructor creates a draft with private thumbnail and price audit then reads it', function (): void {
    Storage::fake('local');
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $response = $this->actingAs($user)->post(route('instructor.courses.store'), [
        'title' => 'Khóa học mới', 'category_id' => $category->id, 'price' => '499000',
        'sale_price' => '399000', 'thumbnail' => UploadedFile::fake()->image('cover.png'),
    ]);
    $course = Course::where('instructor_id', $user->id)->sole();
    $response->assertRedirect(route('instructor.courses.edit', $course))->assertSessionHas('status', 'Đã lưu bản nháp.');
    expect($course->status)->toBe('draft');
    expect($course->currency)->toBe('VND');
    expect($course->price)->toBe('499000.00');
    expect($course->content_version)->toBe(1);
    expect($course->thumbnail)->toStartWith('course-thumbnails/'.$user->id.'/');
    Storage::disk('local')->assertExists($course->thumbnail);
    $this->assertDatabaseHas('audit_logs', ['course_id' => $course->id, 'actor_id' => $user->id, 'action' => 'course.price_initialized']);
    $this->get(route('instructor.courses.thumbnail', $course))->assertOk()
        ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('draft without a thumbnail can be free and has no revision', function (): void {
    $user = User::factory()->instructor()->create();
    $this->actingAs($user)->post(route('instructor.courses.store'), [
        'title' => 'Miễn phí', 'category_id' => Category::factory()->create()->id, 'price' => '0',
    ])->assertRedirect();
    $course = Course::where('instructor_id', $user->id)->sole();
    expect($course->price)->toBe('0.00');
    expect($course->thumbnail)->toBeNull();
    expect($course->revisions()->count())->toBe(0);
});

test('validation preserves text and rejects invalid prices uploads and protected fields', function (): void {
    Storage::fake('local');
    $user = User::factory()->instructor()->create();
    $this->actingAs($user)->from(route('instructor.courses.create'))->post(route('instructor.courses.store'), [
        'title' => 'Nội dung cần giữ', 'category_id' => Category::factory()->create()->id,
        'price' => '1.50', 'instructor_id' => $user->id, 'status' => 'published',
        'thumbnail' => UploadedFile::fake()->create('cover.svg', 1, 'image/svg+xml'),
    ])->assertRedirect(route('instructor.courses.create'))
        ->assertSessionHasErrors(['price', 'instructor_id', 'status', 'thumbnail'])
        ->assertSessionHasInput('title', 'Nội dung cần giữ');
    $this->assertDatabaseMissing('courses', ['instructor_id' => $user->id]);
    expect(Storage::disk('local')->allFiles())->toBe([]);
    $this->get(route('instructor.courses.create'))->assertSee('Nội dung cần giữ')->assertSee('Chưa lưu được bản nháp');
});

test('oversized images and sale prices not below the base price are rejected', function (): void {
    Storage::fake('local');
    $this->actingAs(User::factory()->instructor()->create())->post(route('instructor.courses.store'), [
        'title' => 'Khóa học', 'category_id' => Category::factory()->create()->id, 'price' => '100', 'sale_price' => '100',
        'thumbnail' => UploadedFile::fake()->image('cover.png')->size(513),
    ])->assertSessionHasErrors(['sale_price', 'thumbnail']);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('updating a draft replaces its thumbnail reference but keeps the old file and rejects a stale tab', function (): void {
    Storage::fake('local');
    $course = Course::factory()->create();
    $oldPath = Storage::disk('local')->putFile('course-thumbnails/'.$course->instructor_id, UploadedFile::fake()->image('old.png'));
    $course->thumbnail = $oldPath;
    $course->saveOrFail();
    $data = ['title' => 'Đã cập nhật', 'category_id' => $course->category_id, 'price' => '500000', 'content_version' => 1];

    $this->actingAs($course->instructor)->put(route('instructor.courses.update', $course), $data + [
        'thumbnail' => UploadedFile::fake()->image('new.png'),
    ])->assertRedirect(route('instructor.courses.edit', $course));
    $course->refresh();
    expect($course->title)->toBe('Đã cập nhật');
    expect($course->content_version)->toBe(2);
    expect($course->thumbnail)->not->toBe($oldPath);
    Storage::disk('local')->assertExists([$oldPath, $course->thumbnail]);
    $this->assertDatabaseHas('audit_logs', ['course_id' => $course->id, 'action' => 'course.price_updated']);

    $this->put(route('instructor.courses.update', $course), array_replace($data, [
        'title' => 'Tab cũ', 'thumbnail' => UploadedFile::fake()->image('stale.png'),
    ]))->assertConflict()->assertSee('Bản nháp đã thay đổi')->assertSee('Tải lại bản nháp');
    expect($course->fresh()->title)->toBe('Đã cập nhật');
    expect(Storage::disk('local')->allFiles())->toHaveCount(2);
});

test('editing a live course cannot reduce the checkout price below the VNPAY minimum', function (): void {
    $course = Course::factory()->create(['price' => 50000]);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->submissions()->forceCreate([
        'revision_id' => $revision->id, 'submitted_by' => $course->instructor_id, 'status' => 'approved',
        'submitted_at' => now(), 'reviewed_by' => User::factory()->admin()->create()->id, 'reviewed_at' => now(),
    ]);
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();

    $this->actingAs($course->instructor)->put(route('instructor.courses.update', $course), [
        'title' => $course->title, 'category_id' => $course->category_id, 'price' => '4999', 'content_version' => 1,
    ])->assertSessionHasErrors(['price']);

    expect($course->fresh()->price)->toBe('50000.00');
});

test('another instructor cannot edit update or read a course thumbnail', function (): void {
    $course = Course::factory()->create();
    $this->actingAs(User::factory()->instructor()->create());
    $this->get(route('instructor.courses.edit', $course))->assertNotFound();
    $this->put(route('instructor.courses.update', $course), [])->assertNotFound();
    $this->get(route('instructor.courses.thumbnail', $course))->assertNotFound();
});

test('non instructor and locked accounts cannot create courses', function (string $state): void {
    $user = match ($state) {
        'locked' => User::factory()->instructor()->locked()->create(),
        'admin' => User::factory()->admin()->create(),
        default => User::factory()->create(),
    };

    if ($state === 'locked') {
        $this->actingAs($user)
            ->get(route('instructor.courses.create'))
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
        $this->assertGuest();

        $this->actingAs($user)
            ->postJson(route('instructor.courses.store'), [])
            ->assertForbidden();

        return;
    }

    $this->actingAs($user)->get(route('instructor.courses.create'))->assertForbidden();
    $this->post(route('instructor.courses.store'), [])->assertForbidden();
})->with(['student', 'admin', 'locked']);

test('courses with revisions stay outside the basic editor', function (): void {
    $course = Course::factory()->create();
    CourseRevision::factory()->for($course)->create();
    $this->actingAs($course->instructor)->get(route('instructor.courses.edit', $course))->assertForbidden();
});

test('external thumbnail urls cannot be fetched through the private thumbnail route', function (): void {
    $course = Course::factory()->create(['thumbnail' => 'https://example.test/private.png']);
    $this->actingAs($course->instructor)->get(route('instructor.courses.thumbnail', $course))->assertNotFound();
});

test('failed storage does not create a draft or audit', function (): void {
    Exceptions::fake();
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('putFile')->once()->andReturn(false);
    Storage::shouldReceive('disk')->once()->with('local')->andReturn($disk);

    $this->actingAs($user)->post(route('instructor.courses.store'), [
        'title' => 'Không lưu được', 'category_id' => $category->id, 'price' => '0',
        'thumbnail' => UploadedFile::fake()->image('cover.png'),
    ])->assertInternalServerError();
    $this->assertDatabaseMissing('courses', ['instructor_id' => $user->id]);
    $this->assertDatabaseMissing('audit_logs', ['actor_id' => $user->id]);
    Exceptions::assertReported(RuntimeException::class);
});

test('failed audit rolls back the course and discards only its new upload', function (): void {
    Exceptions::fake();
    Storage::fake('local');
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $event = 'eloquent.creating: '.AuditLog::class;
    Event::listen($event, function (): never {
        throw new RuntimeException('Audit unavailable');
    });
    try {
        $this->actingAs($user)->post(route('instructor.courses.store'), [
            'title' => 'Không lưu được', 'category_id' => $category->id, 'price' => '0',
            'thumbnail' => UploadedFile::fake()->image('cover.png'),
        ])->assertInternalServerError();
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseMissing('courses', ['instructor_id' => $user->id]);
    $this->assertDatabaseMissing('audit_logs', ['actor_id' => $user->id]);
    expect(Storage::disk('local')->allFiles())->toBe([]);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Audit unavailable');
});
