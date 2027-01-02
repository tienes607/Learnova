<?php

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Services\PublicCourseDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * @param  array<string, mixed>  $courseAttrs
 * @param  array<string, mixed>  $revisionAttrs
 */
function createDetailPublishedCourse(array $courseAttrs = [], array $revisionAttrs = []): Course
{
    $course = Course::factory()->create(array_merge([
        'title' => 'Tiêu đề bản nháp nội bộ',
        'short_description' => 'Mô tả ngắn bản nháp nội bộ',
        'description' => 'Mô tả dài bản nháp nội bộ chưa được duyệt',
        'price' => '499000',
        'sale_price' => null,
        'level' => 'beginner',
    ], $courseAttrs));

    $defaultSnapshot = [
        'schema_version' => 1,
        'short_description' => 'Tóm tắt khóa học từ phiên bản đã xuất bản.',
        'description' => 'Mô tả chi tiết khóa học công khai đã qua kiểm duyệt.',
        'objectives' => "- Xây dựng ứng dụng web hoàn chỉnh\n- Hiểu rõ kiến trúc hệ thống",
        'prerequisites' => "- Biết cơ bản HTML và CSS\n- Có máy tính cá nhân",
        'sections' => [
            [
                'section_id' => 1,
                'title' => 'Khởi động dự án',
                'order_index' => 1,
                'lessons' => [
                    [
                        'lesson_id' => 1,
                        'title' => 'Cài đặt môi trường',
                        'content' => 'Nội dung văn bản riêng tư của bài học 1.',
                        'media_type' => 'video',
                        'duration' => 25,
                        'order_index' => 1,
                        'assets' => [
                            [
                                'asset_id' => 10,
                                'kind' => 'video',
                                'storage_disk' => 'lesson_assets_s3',
                                'object_key' => 'courses/1/lessons/1/private-video.mp4',
                                'object_version' => 'ver-secret-001',
                                'original_name' => 'lesson-1.mp4',
                                'mime_type' => 'video/mp4',
                                'size_bytes' => 1024,
                                'sha256' => str_repeat('a', 64),
                                'order_index' => 1,
                            ],
                            [
                                'asset_id' => 11,
                                'kind' => 'document',
                                'storage_disk' => 'lesson_assets_s3',
                                'object_key' => 'courses/1/lessons/1/private-handout.pdf',
                                'object_version' => 'ver-secret-002',
                                'original_name' => 'handout.pdf',
                                'mime_type' => 'application/pdf',
                                'size_bytes' => 512,
                                'sha256' => str_repeat('b', 64),
                                'order_index' => 2,
                            ],
                        ],
                    ],
                    [
                        'lesson_id' => 2,
                        'title' => 'Tài liệu nền tảng',
                        'content' => 'Nội dung văn bản riêng tư của bài học 2.',
                        'media_type' => 'text',
                        'duration' => 15,
                        'order_index' => 2,
                        'assets' => [],
                    ],
                ],
            ],
        ],
    ];

    $revision = CourseRevision::factory()->for($course)->create(array_merge([
        'version_no' => 1,
        'source_edit_version' => 1,
        'title' => 'Khóa học công khai chuẩn MVP',
        'category_id' => $course->category_id,
        'level' => $course->level,
        'thumbnail' => null,
        'content_snapshot' => $defaultSnapshot,
    ], $revisionAttrs));

    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    return $course->fresh(['instructor', 'publishedRevision.category']);
}

function grantDetailCourseAccess(Course $course, User $user, bool $revoked = false, ?User $revoker = null): Enrollment
{
    $enrollment = new Enrollment;
    $enrollment->forceFill([
        'user_id' => $user->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $grant = new EnrollmentGrant;
    $grant->forceFill([
        'enrollment_id' => $enrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'detail-test-'.$enrollment->id,
        'granted_at' => now(),
        'granted_revision_id' => $course->published_revision_id,
        'revoked_at' => $revoked ? now() : null,
        'revoked_by' => $revoked ? ($revoker?->id ?? User::factory()->admin()->create()->id) : null,
        'revocation_reason' => $revoked ? 'Thu hồi quyền kiểm thử.' : null,
    ])->saveOrFail();

    return $enrollment;
}

function addDetailCourseReview(Course $course, int $rating, string $comment, string $status = 'published'): Review
{
    $learner = User::factory()->create();
    $enrollment = grantDetailCourseAccess($course, $learner);

    $review = new Review;
    $review->forceFill([
        'enrollment_id' => $enrollment->id,
        'rating' => $rating,
        'comment' => $comment,
        'status' => $status,
        'deleted_at' => $status === 'deleted' ? now() : null,
    ])->saveOrFail();

    return $review;
}

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
});

test('course detail returns 404 for draft, unpublished, blocked, soft-deleted, or nonexistent courses', function (): void {
    $category = Category::factory()->create();
    $admin = User::factory()->admin()->create();

    $draft = Course::factory()->for($category)->create();

    $unpublished = createDetailPublishedCourse(['category_id' => $category->id]);
    $unpublished->forceFill(['status' => 'unpublished'])->saveOrFail();

    $blocked = createDetailPublishedCourse(['category_id' => $category->id]);
    $blocked->forceFill([
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Vi phạm nội dung.',
    ])->saveOrFail();

    $deleted = createDetailPublishedCourse(['category_id' => $category->id]);
    $deletedSlug = $deleted->slug;
    $deleted->delete();

    $this->get(route('catalog.courses.show', $draft))->assertNotFound();
    $this->get(route('catalog.courses.show', $unpublished))->assertNotFound();
    $this->get(route('catalog.courses.show', $blocked))->assertNotFound();
    $this->get(route('catalog.courses.show', ['course' => $deletedSlug]))->assertNotFound();
    $this->get(route('catalog.courses.show', ['course' => 'khoa-hoc-khong-ton-tai']))->assertNotFound();
});

test('course detail renders published revision metadata and syllabus safely without leaking drafts, private assets, instructor contacts, or out-of-scope features', function (): void {
    $parentCategory = Category::factory()->create(['name' => 'Kỹ thuật phần mềm']);
    $childCategory = Category::factory()->create(['name' => 'Backend PHP', 'parent_id' => $parentCategory->id]);
    $instructor = User::factory()->instructor()->create([
        'name' => 'Nguyễn Minh Hoàng',
        'email' => 'private-instructor-email@learnova.test',
        'phone' => '0987654321',
        'bio' => 'Kiến trúc sư phần mềm với 10 năm kinh nghiệm.',
        'experience' => 'Đã đào tạo hơn 200 kỹ sư backend tại các dự án sản phẩm.',
    ]);

    $fiveSections = [];
    for ($i = 1; $i <= 5; $i++) {
        $fiveSections[] = [
            'section_id' => $i,
            'title' => "Chương số {$i} công khai",
            'order_index' => $i,
            'lessons' => [
                [
                    'lesson_id' => $i * 10,
                    'title' => "Bài giảng số {$i}",
                    'content' => "Nội dung riêng tư bí mật bài {$i}",
                    'media_type' => $i === 1 ? 'video' : 'text',
                    'duration' => 20,
                    'order_index' => 1,
                    'assets' => $i === 1 ? [
                        [
                            'asset_id' => 99,
                            'kind' => 'video',
                            'storage_disk' => 'lesson_assets_s3',
                            'object_key' => 'courses/9/lessons/10/secret-video-key.mp4',
                            'object_version' => 'secret-s3-version-xyz',
                            'original_name' => 'secret.mp4',
                            'mime_type' => 'video/mp4',
                            'size_bytes' => 2048,
                            'sha256' => str_repeat('c', 64),
                            'order_index' => 1,
                        ],
                        [
                            'asset_id' => 100,
                            'kind' => 'document',
                            'storage_disk' => 'lesson_assets_s3',
                            'object_key' => 'courses/9/lessons/10/secret-doc.pdf',
                            'object_version' => 'secret-doc-version',
                            'original_name' => 'slides.pdf',
                            'mime_type' => 'application/pdf',
                            'size_bytes' => 1024,
                            'sha256' => str_repeat('d', 64),
                            'order_index' => 2,
                        ],
                    ] : [],
                ],
            ],
        ];
    }

    $course = createDetailPublishedCourse(
        [
            'instructor_id' => $instructor->id,
            'category_id' => $childCategory->id,
            'title' => 'Tiêu đề bản nháp nội bộ KHÔNG ĐƯỢC LỘ',
            'description' => 'Mô tả bản nháp nội bộ KHÔNG ĐƯỢC LỘ',
            'price' => '899000',
            'sale_price' => '599000',
            'level' => 'intermediate',
        ],
        [
            'title' => 'Laravel Thực Chiến <script>alert("xss")</script>',
            'category_id' => $childCategory->id,
            'level' => 'intermediate',
            'content_snapshot' => [
                'schema_version' => 1,
                'short_description' => 'Xây dựng hệ thống backend sạch và an toàn.',
                'description' => 'Mô tả chi tiết từ phiên bản xuất bản v1.',
                'objectives' => "- Làm chủ Eloquent <script>alert(\"obj\")</script>\n- Viết test Pest hiệu quả",
                'prerequisites' => "- Biết PHP cơ bản\n- Hiểu HTTP REST",
                'sections' => $fiveSections,
            ],
        ],
    );

    // Pending revision v2 must NOT overwrite the live published revision v1.
    CourseRevision::factory()->for($course)->create([
        'version_no' => 2,
        'source_edit_version' => 2,
        'title' => 'Tiêu đề v2 đang chờ kiểm duyệt',
        'category_id' => $childCategory->id,
    ]);

    $this->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Laravel Thực Chiến <script>alert("xss")</script>')
        ->assertDontSee('<script>alert("xss")</script>', false)
        ->assertDontSee('<script>alert("obj")</script>', false)
        ->assertSee('Kỹ thuật phần mềm')
        ->assertSee('Backend PHP')
        ->assertSee('Trung cấp')
        ->assertSee('599.000 ₫')
        ->assertSee('899.000 ₫')
        ->assertSee('Xây dựng hệ thống backend sạch và an toàn.')
        ->assertSee('Mô tả chi tiết từ phiên bản xuất bản v1.')
        ->assertSee('Viết test Pest hiệu quả')
        ->assertSee('Biết PHP cơ bản')
        ->assertSee('Chương số 1 công khai')
        ->assertSee('Bài giảng số 1')
        ->assertSee('Xem tất cả 5 chương')
        ->assertSee('1 tài liệu đính kèm')
        ->assertSee('Nguyễn Minh Hoàng')
        ->assertSee('Kiến trúc sư phần mềm với 10 năm kinh nghiệm.')
        ->assertSee('Đã đào tạo hơn 200 kỹ sư backend tại các dự án sản phẩm.')
        ->assertSee('v1')
        ->assertDontSee('Tiêu đề bản nháp nội bộ KHÔNG ĐƯỢC LỘ')
        ->assertDontSee('Mô tả bản nháp nội bộ KHÔNG ĐƯỢC LỘ')
        ->assertDontSee('Tiêu đề v2 đang chờ kiểm duyệt')
        ->assertDontSee('Nội dung riêng tư bí mật bài 1')
        ->assertDontSee('courses/9/lessons/10/secret-video-key.mp4')
        ->assertDontSee('secret-s3-version-xyz')
        ->assertDontSee('private-instructor-email@learnova.test')
        ->assertDontSee('0987654321')
        ->assertDontSee('Thêm vào giỏ hàng')
        ->assertDontSee('Chứng nhận')
        ->assertDontSee('Xem bài học thử');
});

test('course detail aggregates and renders only published non-deleted reviews and escapes review comments', function (): void {
    $course = createDetailPublishedCourse();

    // Zero reviews state first.
    $this->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Chưa có đánh giá');

    // Valid published reviews: 5, 5, 4, 2 => average 4.0, total 4.
    addDetailCourseReview($course, 5, 'Khóa học rất dễ hiểu và thực tế.', 'published');
    addDetailCourseReview($course, 5, 'Bài giảng chi tiết <script>alert("rev")</script>', 'published');
    addDetailCourseReview($course, 4, 'Nội dung tốt, tốc độ hợp lý.', 'published');
    addDetailCourseReview($course, 2, 'Cần thêm ví dụ nâng cao.', 'published');

    // Hidden & deleted reviews must be excluded completely from average, count, and display.
    addDetailCourseReview($course, 1, 'Bình luận ẩn không được hiển thị.', 'hidden');
    addDetailCourseReview($course, 1, 'Bình luận đã xóa không được hiển thị.', 'deleted');

    $this->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('4.0')
        ->assertSee('(4 đánh giá)')
        ->assertSee('Đánh giá (4)')
        ->assertSee('Từ 4 đánh giá hợp lệ')
        ->assertSee('Khóa học rất dễ hiểu và thực tế.')
        ->assertSee('Bài giảng chi tiết <script>alert("rev")</script>')
        ->assertDontSee('<script>alert("rev")</script>', false)
        ->assertDontSee('Bình luận ẩn không được hiển thị.')
        ->assertDontSee('Bình luận đã xóa không được hiển thị.');
});

test('course detail computes CTA state from server entitlement and ownership rules', function (): void {
    $owner = User::factory()->instructor()->create();
    $otherInstructor = User::factory()->instructor()->create();
    $student = User::factory()->create();
    $revokedStudent = User::factory()->create();
    $lockedUser = User::factory()->locked()->create();
    $admin = User::factory()->admin()->create();

    $paidCourse = createDetailPublishedCourse([
        'instructor_id' => $owner->id,
        'price' => '499000',
        'sale_price' => '299000',
    ]);
    $freeCourse = createDetailPublishedCourse([
        'instructor_id' => $owner->id,
        'price' => '0',
        'sale_price' => null,
    ]);

    // Grant active entitlement to a non-owner instructor (verifying OD-11: entitlement independent of role)
    // and revoked entitlement to another student (verifying active learner count excludes revoked grants).
    grantDetailCourseAccess($paidCourse, $otherInstructor, false);
    grantDetailCourseAccess($paidCourse, $revokedStudent, true, $admin);

    // 1. Guest sees login CTA for both paid and free courses, plus active learner count = 1 (excludes revoked).
    $this->get(route('catalog.courses.show', $paidCourse))
        ->assertOk()
        ->assertSee('Đăng nhập để mua khóa học')
        ->assertSee(route('login'))
        ->assertSee('1 học viên');

    $this->get(route('catalog.courses.show', $freeCourse))
        ->assertOk()
        ->assertSee('Đăng nhập để đăng ký miễn phí')
        ->assertSee('Miễn phí');

    // 2. Owner instructor cannot self-purchase own course.
    $this->actingAs($owner)
        ->get(route('catalog.courses.show', $paidCourse))
        ->assertOk()
        ->assertSee('Bạn là giảng viên sở hữu khóa học này')
        ->assertDontSee('Mua khóa học ngay');

    // 3. Active student without grant sees buy/free-enroll CTA depending on effective price.
    $this->actingAs($student)
        ->get(route('catalog.courses.show', $paidCourse))
        ->assertOk()
        ->assertSee('Mua khóa học ngay')
        ->assertSee('299.000 ₫')
        ->assertSee('499.000 ₫');

    $this->actingAs($student)
        ->get(route('catalog.courses.show', $freeCourse))
        ->assertOk()
        ->assertSee('Đăng ký học miễn phí')
        ->assertSee('Miễn phí');

    // 4. Non-owner user with active grant sees enrolled state regardless of role (OD-11).
    $this->actingAs($otherInstructor)
        ->get(route('catalog.courses.show', $paidCourse))
        ->assertOk()
        ->assertSee('Bạn đã có quyền học khóa học này.')
        ->assertSee('Vào học ngay')
        ->assertDontSee('Mua khóa học ngay');

    // 5. User with revoked grant sees revoked notice and cannot re-enroll/buy.
    $this->actingAs($revokedStudent)
        ->get(route('catalog.courses.show', $paidCourse))
        ->assertOk()
        ->assertSee('Quyền học của bạn cho khóa học này hiện đang bị thu hồi.')
        ->assertDontSee('Mua khóa học ngay')
        ->assertDontSee('Đăng ký học miễn phí');

    // 6. Locked account is signed out by EnsureUserIsActive middleware and service still marks CTA as account_restricted.
    expect(app(PublicCourseDetailService::class)->buildPublicDetail($paidCourse, $lockedUser)['cta_state'])
        ->toBe('account_restricted');

    $this->actingAs($lockedUser)
        ->get(route('catalog.courses.show', $paidCourse))
        ->assertRedirect(route('home'))
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('an existing grant prevents a second purchase even after revocation', function (bool $revoked): void {
    $student = User::factory()->create();
    $course = createDetailPublishedCourse();
    grantDetailCourseAccess($course, $student, $revoked);

    $this->actingAs($student)->post(route('orders.store', $course), ['checkout_key' => (string) Str::uuid()])
        ->assertRedirectToRoute('catalog.courses.show', $course)
        ->assertSessionHasErrors('order');

    $this->assertDatabaseMissing(Order::class, ['user_id' => $student->id, 'course_id' => $course->id]);
})->with(['active' => false, 'revoked' => true]);

test('home and catalog course cards link to the public course detail page', function (): void {
    $course = createDetailPublishedCourse([], ['title' => 'Khóa học liên kết từ thẻ']);
    $detailUrl = route('catalog.courses.show', $course);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee($detailUrl, false);

    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertSee($detailUrl, false);
});

test('course detail executes a constant number of queries regardless of review count', function (): void {
    $course = createDetailPublishedCourse();

    addDetailCourseReview($course, 5, 'Đánh giá 1', 'published');
    addDetailCourseReview($course, 4, 'Đánh giá 2', 'published');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('catalog.courses.show', $course))->assertOk();
    $queriesForTwoReviews = count(DB::getQueryLog());

    for ($i = 3; $i <= 8; $i++) {
        addDetailCourseReview($course, 5, "Đánh giá {$i}", 'published');
    }

    DB::flushQueryLog();
    $this->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Đánh giá (8)');
    $queriesForEightReviews = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesForEightReviews)->toBe($queriesForTwoReviews);
});

test('the instructor avatar is public only through a publicly available course', function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);
    Storage::put('avatars/teacher.png', UploadedFile::fake()->image('teacher.png')->getContent());
    $course = createDetailPublishedCourse();
    $url = route('catalog.courses.instructor-avatar', $course);

    $this->get(route('catalog.courses.show', $course))->assertOk()->assertDontSee($url);
    $this->get($url)->assertNotFound();

    $course->instructor->update(['avatar' => 'avatars/teacher.png']);
    $this->get(route('catalog.courses.show', $course))->assertOk()->assertSee($url);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');

    $course->forceFill(['status' => 'unpublished'])->save();
    $this->get($url)->assertNotFound();
});
