<?php

use App\Livewire\Student\Catalog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use App\Services\CourseThumbnailStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

/**
 * @param  array<string, mixed>  $courseAttrs
 * @param  array<string, mixed>  $revisionAttrs
 */
function createPublishedCourse(array $courseAttrs = [], array $revisionAttrs = []): Course
{
    $course = Course::factory()->create(array_merge([
        'title' => 'Tiêu đề bản nháp nội bộ',
        'price' => '499000',
        'sale_price' => null,
        'level' => 'beginner',
    ], $courseAttrs));

    $revision = CourseRevision::factory()->for($course)->create(array_merge([
        'version_no' => 1,
        'source_edit_version' => 1,
        'title' => $courseAttrs['title'] ?? 'Khóa học công khai',
        'category_id' => $course->category_id,
        'level' => $course->level,
        'thumbnail' => null,
        'content_snapshot' => [
            'schema_version' => 1,
            'sections' => [
                [
                    'section_id' => 1,
                    'title' => 'Chương 1',
                    'order_index' => 1,
                    'lessons' => [
                        ['lesson_id' => 1, 'title' => 'Bài 1', 'media_type' => 'video', 'duration' => 30, 'order_index' => 1, 'assets' => []],
                        ['lesson_id' => 2, 'title' => 'Bài 2', 'media_type' => 'text', 'duration' => 15, 'order_index' => 2, 'assets' => []],
                    ],
                ],
            ],
        ],
    ], $revisionAttrs));

    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    return $course->fresh(['instructor', 'publishedRevision.category']);
}

function addCourseReview(Course $course, int $rating, string $status = 'published'): Review
{
    $learner = User::factory()->create();
    $enrollment = new Enrollment;
    $enrollment->forceFill([
        'user_id' => $learner->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $review = new Review;
    $review->forceFill([
        'enrollment_id' => $enrollment->id,
        'rating' => $rating,
        'comment' => 'Nhận xét kiểm thử.',
        'status' => $status,
        'deleted_at' => $status === 'deleted' ? now() : null,
    ])->saveOrFail();

    return $review;
}

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.thumbnail_disk' => 'local']);
});

test('home and catalog show only published non-blocked courses using published revision metadata without leaking drafts', function (): void {
    $category = Category::factory()->create(['name' => 'Lập trình Web']);
    $admin = User::factory()->admin()->create();

    $published = createPublishedCourse(
        [
            'category_id' => $category->id,
            'title' => 'Bản nháp bí mật chưa được duyệt',
            'price' => '799000',
            'sale_price' => '599000',
        ],
        [
            'title' => 'Laravel thực chiến bản công khai',
            'category_id' => $category->id,
            'level' => 'intermediate',
        ],
    );

    // Pending revision v2 must NOT overwrite public metadata.
    CourseRevision::factory()->for($published)->create([
        'version_no' => 2,
        'source_edit_version' => 2,
        'title' => 'Tiêu đề v2 đang chờ duyệt',
        'category_id' => $category->id,
    ]);

    // Draft, unpublished, blocked, and soft-deleted courses must never be exposed.
    Course::factory()->for($category)->create(['title' => 'Khóa nháp chưa xuất bản']);

    $unpublished = createPublishedCourse(['category_id' => $category->id], ['title' => 'Khóa đã gỡ xuất bản']);
    $unpublished->forceFill(['status' => 'unpublished'])->saveOrFail();

    $blocked = createPublishedCourse(['category_id' => $category->id], ['title' => 'Khóa bị khóa quản trị']);
    $blocked->forceFill([
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Vi phạm chính sách.',
    ])->saveOrFail();

    $deleted = createPublishedCourse(['category_id' => $category->id], ['title' => 'Khóa đã xóa mềm']);
    $deleted->delete();

    foreach ([route('home'), route('catalog.index')] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('Laravel thực chiến bản công khai')
            ->assertSee('599.000 ₫')
            ->assertSee('799.000 ₫')
            ->assertDontSee('Bản nháp bí mật chưa được duyệt')
            ->assertDontSee('Tiêu đề v2 đang chờ duyệt')
            ->assertDontSee('Khóa nháp chưa xuất bản')
            ->assertDontSee('Khóa đã gỡ xuất bản')
            ->assertDontSee('Khóa bị khóa quản trị')
            ->assertDontSee('Khóa đã xóa mềm')
            ->assertDontSee($published->instructor->email);
    }
});

test('catalog supports title search wildcard escaping hierarchical categories levels effective price valid ratings and sorting', function (): void {
    $parentCategory = Category::factory()->create(['name' => 'Kỹ thuật phần mềm']);
    $childCategory = Category::factory()->create(['name' => 'Backend Laravel', 'parent_id' => $parentCategory->id]);
    $otherCategory = Category::factory()->create(['name' => 'Thiết kế đồ họa']);

    $laravelCourse = createPublishedCourse(
        [
            'category_id' => $childCategory->id,
            'price' => '600000',
            'sale_price' => '350000',
            'level' => 'intermediate',
        ],
        [
            'title' => 'Giảm 50% Backend <script>alert(1)</script>',
            'category_id' => $childCategory->id,
            'level' => 'intermediate',
        ],
    );
    addCourseReview($laravelCourse, 5, 'published');
    addCourseReview($laravelCourse, 1, 'hidden'); // Must NOT affect average rating!
    addCourseReview($laravelCourse, 1, 'deleted'); // Must NOT affect average rating!

    $freeDesignCourse = createPublishedCourse(
        [
            'category_id' => $otherCategory->id,
            'price' => '0',
            'sale_price' => null,
            'level' => 'beginner',
        ],
        [
            'title' => 'Thiết kế UI miễn phí',
            'category_id' => $otherCategory->id,
            'level' => 'beginner',
        ],
    );
    addCourseReview($freeDesignCourse, 3, 'published');

    // Wildcard % search & XSS escaping on published revision title.
    Livewire::test(Catalog::class)
        ->set('q', '50%')
        ->assertSee('Giảm 50% Backend <script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Thiết kế UI miễn phí');

    // Selecting parent category includes courses in child category.
    Livewire::test(Catalog::class)
        ->set('categories', [$parentCategory->id])
        ->assertSee('Giảm 50% Backend')
        ->assertDontSee('Thiết kế UI miễn phí');

    // Free price filter returns only 0 VND course.
    Livewire::test(Catalog::class)
        ->set('price', 'free')
        ->assertSee('Thiết kế UI miễn phí')
        ->assertDontSee('Giảm 50% Backend');

    // Under 500k uses effective price (350k sale_price matches even though list price is 600k).
    Livewire::test(Catalog::class)
        ->set('price', 'under_500k')
        ->assertSee('Giảm 50% Backend')
        ->assertSee('Thiết kế UI miễn phí');

    // Min rating 4.5 includes course with 5.0 published rating (ignoring hidden/deleted 1-star reviews) and excludes 3.0 course.
    Livewire::test(Catalog::class)
        ->set('minRating', '4.5')
        ->assertSee('Giảm 50% Backend')
        ->assertSee('5.0')
        ->assertSee('(1)')
        ->assertDontSee('Thiết kế UI miễn phí');

    // Level filter + clearAllFilters.
    Livewire::test(Catalog::class)
        ->set('levels', ['beginner'])
        ->assertSee('Thiết kế UI miễn phí')
        ->assertDontSee('Giảm 50% Backend')
        ->call('clearAllFilters')
        ->assertSee('Giảm 50% Backend')
        ->assertSee('Thiết kế UI miễn phí');

    // Untrusted URL parameters are sanitized safely.
    $this->get(route('catalog.index', [
        'sort' => 'DROP TABLE courses',
        'price' => 'hacked',
        'minRating' => '999',
    ]))->assertOk();
});

test('public course thumbnail endpoint streams only published revision thumbnail and blocks drafts or blocked courses', function (): void {
    config(['course-basic.thumbnail_disk' => 'course_thumbnails_s3']);
    Storage::fake('course_thumbnails_s3');

    $instructor = User::factory()->instructor()->create();
    $publishedThumb = app(CourseThumbnailStorage::class)->store(
        UploadedFile::fake()->image('published.png'),
        (int) $instructor->id,
    );
    $draftThumb = app(CourseThumbnailStorage::class)->store(
        UploadedFile::fake()->image('draft-only.png'),
        (int) $instructor->id,
    );

    $published = createPublishedCourse(
        ['instructor_id' => $instructor->id, 'thumbnail' => $draftThumb],
        ['thumbnail' => $publishedThumb, 'title' => 'Khóa có ảnh công khai'],
    );

    $this->get(route('catalog.courses.thumbnail', $published))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    // Draft course without published revision -> 404.
    $draft = Course::factory()->for($instructor, 'instructor')->create(['thumbnail' => $draftThumb]);
    $this->get(route('catalog.courses.thumbnail', $draft))->assertNotFound();

    // Blocked published course -> 404.
    $admin = User::factory()->admin()->create();
    $published->forceFill([
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Tạm khóa kiểm tra.',
    ])->saveOrFail();
    $this->get(route('catalog.courses.thumbnail', $published))->assertNotFound();
});

test('catalog paginates published courses and executes a constant number of queries without n plus one', function (): void {
    $category = Category::factory()->create();

    createPublishedCourse(['category_id' => $category->id], ['title' => 'Khóa học 01', 'category_id' => $category->id]);
    createPublishedCourse(['category_id' => $category->id], ['title' => 'Khóa học 02', 'category_id' => $category->id]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('catalog.index'))->assertOk();
    $queriesForTwo = count(DB::getQueryLog());

    for ($i = 3; $i <= 8; $i++) {
        createPublishedCourse(['category_id' => $category->id], ['title' => sprintf('Khóa học %02d', $i), 'category_id' => $category->id]);
    }

    DB::flushQueryLog();
    $this->get(route('catalog.index'))->assertOk()->assertSee('Hiển thị 1–6');
    $queriesForEight = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesForEight)->toBe($queriesForTwo);
});
