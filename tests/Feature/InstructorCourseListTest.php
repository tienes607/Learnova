<?php

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseThumbnailStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true, 'course-basic.thumbnail_disk' => 'local']);
});

test('course list enforces feature flag authentication and active instructor access', function (): void {
    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.courses.index'))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.courses.index'))->assertUnauthorized();

    $student = User::factory()->create();
    $this->actingAs($student)->get(route('instructor.courses.index'))->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('instructor.courses.index'))->assertForbidden();

    $lockedInstructor = User::factory()->instructor()->locked()->create();
    $this->actingAs($lockedInstructor)
        ->get(route('instructor.courses.index'))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
    $this->assertGuest();
});

test('instructors can switch between their finance panel and course studio when course management is enabled', function (): void {
    $instructor = User::factory()->instructor()->create();
    $overview = route('filament.instructor.pages.instructor-revenue-overview');
    $history = route('filament.instructor.pages.instructor-cash-flow-history');
    $studioRevenue = route('instructor.revenue.index');
    $studioPayouts = route('instructor.payouts.index');
    $courses = route('instructor.courses.index');

    $this->actingAs($instructor)->get($overview)->assertRedirect($courses);
    $this->get($courses)->assertOk()
        ->assertSee('Số dư &amp; doanh thu', false)
        ->assertSee('Tổng quan thu nhập')
        ->assertSee('Tài khoản nhận tiền')
        ->assertDontSee('href="'.$overview.'"', false)
        ->assertSee('href="'.$studioRevenue.'"', false)
        ->assertSee('href="'.$studioPayouts.'"', false);
    $this->get($studioRevenue)->assertOk()
        ->assertSee('Báo cáo doanh thu');
    $this->get($studioPayouts)->assertOk()
        ->assertSee('Số dư &amp; chi trả', false)
        ->assertSee('Lịch sử chia doanh thu')
        ->assertSee('Lịch sử chi trả')
        ->assertSee('Hoàn tiền &amp; điều chỉnh', false);
    $this->get($history)->assertOk()
        ->assertSee('href="'.$courses.'"', false)
        ->assertDontSee('href="'.$overview.'"', false);
});

test('the finance panel hides the course studio when course management is disabled', function (): void {
    config(['course-basic.enabled' => false]);

    $this->actingAs(User::factory()->instructor()->create())
        ->get(route('filament.instructor.pages.instructor-revenue-overview'))
        ->assertOk()
        ->assertDontSee('href="'.route('instructor.courses.index').'"', false);
});

test('the course studio keeps its own section links when finance access is revoked', function (): void {
    $instructor = User::factory()->instructor()->create();
    DB::table('role_permissions')->where('role', 'instructor')->where('permission', 'payouts.view-own')->delete();

    $this->actingAs($instructor)->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('href="'.route('instructor.revenue.index').'"', false)
        ->assertSee('href="'.route('instructor.payouts.index').'"', false)
        ->assertDontSee('href="'.route('filament.instructor.pages.instructor-revenue-overview').'"', false)
        ->assertDontSee('href="'.route('filament.instructor.pages.instructor-cash-flow-history').'"', false);
});

test('instructor only sees their own non-deleted courses with correct edit link permissions', function (): void {
    $instructor = User::factory()->instructor()->create();
    $otherInstructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();

    $editableDraft = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa nháp có thể sửa',
        'price' => '99999999999999999',
        'sale_price' => '99999999999999998',
    ]);

    $publishedCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa đã xuất bản của tôi',
        'price' => '0',
    ]);
    $revision = CourseRevision::factory()->for($publishedCourse)->create();
    $publishedCourse->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $blockedDraft = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa nháp bị khóa',
    ]);
    $blockedDraft->forceFill([
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Vi phạm bản quyền nội dung.',
    ])->saveOrFail();

    $deletedCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa đã xóa mềm',
    ]);
    $deletedCourse->delete();

    Course::factory()->for($otherInstructor, 'instructor')->create([
        'title' => 'Khóa bí mật của giảng viên khác',
    ]);

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Khóa nháp có thể sửa')
        ->assertSee('Khóa đã xuất bản của tôi')
        ->assertSee('Khóa nháp bị khóa')
        ->assertSee('Đang bị khóa')
        ->assertSee('Miễn phí')
        ->assertSee('99.999.999.999.999.998 ₫')
        ->assertSee('99.999.999.999.999.999 ₫')
        ->assertSee(route('instructor.courses.edit', $editableDraft))
        ->assertDontSee(route('instructor.courses.edit', $publishedCourse))
        ->assertDontSee(route('instructor.courses.edit', $blockedDraft))
        ->assertDontSee('Khóa đã xóa mềm')
        ->assertDontSee('Khóa bí mật của giảng viên khác');

    expect($response->viewData('summary'))->toBe([
        'total' => 3,
        'published' => 1,
        'draft' => 2,
        'pending_review' => 0,
        'rejected' => 0,
    ]);
});

test('course list counts only active lessons active grants and displays latest submission badge', function (): void {
    $instructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa học có thống kê chuẩn',
    ]);

    $activeSection = Section::factory()->for($course)->create(['order_index' => 1]);
    Lesson::factory()->for($activeSection)->create(['order_index' => 1]);
    Lesson::factory()->for($activeSection)->create(['order_index' => 2, 'archived_at' => now()]);

    $archivedSection = Section::factory()->for($course)->create(['order_index' => 2, 'archived_at' => now()]);
    Lesson::factory()->for($archivedSection)->create(['order_index' => 1]);

    $revision = CourseRevision::factory()->for($course)->create(['version_no' => 1]);
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $pendingRevision = CourseRevision::factory()->for($course)->create(['version_no' => 2, 'source_edit_version' => 2]);
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $course->id,
        'revision_id' => $pendingRevision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->saveOrFail();

    $activeLearner = User::factory()->create();
    $activeEnrollment = new Enrollment;
    $activeEnrollment->forceFill([
        'user_id' => $activeLearner->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $activeGrant = new EnrollmentGrant;
    $activeGrant->forceFill([
        'enrollment_id' => $activeEnrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'test-active-grant-'.$activeEnrollment->id,
        'granted_at' => now(),
        'granted_revision_id' => $revision->id,
    ])->saveOrFail();

    $revokedLearner = User::factory()->create();
    $revokedEnrollment = new Enrollment;
    $revokedEnrollment->forceFill([
        'user_id' => $revokedLearner->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $revokedGrant = new EnrollmentGrant;
    $revokedGrant->forceFill([
        'enrollment_id' => $revokedEnrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'test-revoked-grant-'.$revokedEnrollment->id,
        'granted_at' => now(),
        'granted_revision_id' => $revision->id,
        'revoked_at' => now(),
        'revoked_by' => $admin->id,
        'revocation_reason' => 'Thu hồi quyền để kiểm thử.',
    ])->saveOrFail();

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Đã xuất bản')
        ->assertSee('Chờ duyệt');

    $listedCourse = $response->viewData('courses')->first();
    expect($listedCourse->active_lessons_count)->toBe(1);
    expect($listedCourse->active_enrollments_count)->toBe(1);
    expect($response->viewData('summary')['pending_review'])->toBe(1);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['review_status' => 'pending']))
        ->assertOk()
        ->assertSee('Khóa học có thống kê chuẩn');
});

test('search filters sort pagination and wildcard escaping work cleanly', function (): void {
    $instructor = User::factory()->instructor()->create();
    $webCategory = Category::factory()->create(['name' => 'Lập trình Web']);
    $designCategory = Category::factory()->create(['name' => 'Thiết kế']);

    Course::factory()->for($instructor, 'instructor')->for($webCategory)->create([
        'title' => 'Giảm 50% Laravel <script>alert(1)</script>',
        'price' => '500000',
        'sale_price' => '250000',
    ]);
    Course::factory()->for($instructor, 'instructor')->for($designCategory)->create([
        'title' => 'Thiết kế Figma cơ bản',
        'price' => '300000',
        'sale_price' => null,
    ]);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['q' => '50%']))
        ->assertOk()
        ->assertSee('Giảm 50% Laravel <script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Thiết kế Figma cơ bản');

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['category_id' => $designCategory->id]))
        ->assertOk()
        ->assertSee('Thiết kế Figma cơ bản')
        ->assertDontSee('Giảm 50% Laravel');

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['sort' => 'price_asc']))
        ->assertOk();

    $titles = $response->viewData('courses')->pluck('title')->all();
    expect($titles)->toBe([
        'Giảm 50% Laravel <script>alert(1)</script>',
        'Thiết kế Figma cơ bản',
    ]);

    $unpublished = Course::factory()->for($instructor, 'instructor')->for($webCategory)->create([
        'title' => 'Khóa học tạm ẩn',
        'price' => '600000',
        'sale_price' => null,
    ]);
    $rejectedRevision = CourseRevision::factory()->for($unpublished)->create();
    $unpublished->forceFill([
        'status' => 'unpublished',
        'published_revision_id' => $rejectedRevision->id,
    ])->saveOrFail();

    $admin = User::factory()->admin()->create();
    $rejectedSubmission = new CourseSubmission;
    $rejectedSubmission->forceFill([
        'course_id' => $unpublished->id,
        'revision_id' => $rejectedRevision->id,
        'submitted_by' => $instructor->id,
        'status' => 'rejected',
        'reviewed_by' => $admin->id,
        'reviewed_at' => now(),
        'reason' => 'Thiếu mô tả mục tiêu học tập.',
        'submitted_at' => now(),
    ])->saveOrFail();

    $rejectedResponse = $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['review_status' => 'rejected', 'sort' => 'price_desc']))
        ->assertOk()
        ->assertSee('Khóa học tạm ẩn')
        ->assertSee('Đã ẩn')
        ->assertSee('Bị từ chối')
        ->assertSee('Thiếu mô tả mục tiêu học tập.')
        ->assertDontSee('Thiết kế Figma cơ bản');

    expect($rejectedResponse->viewData('summary')['rejected'])->toBe(1);
});

test('course list paginates and preserves active filter query parameters', function (): void {
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    Course::factory()->count(12)->for($instructor, 'instructor')->for($category)->create([
        'title' => 'Khóa học phân trang',
    ]);

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['status' => 'draft', 'page' => 2]))
        ->assertOk();

    $paginator = $response->viewData('courses');
    expect($paginator->count())->toBe(2);
    expect($paginator->total())->toBe(12);
    expect($paginator->previousPageUrl())->toContain('status=draft');
});

test('invalid filter query parameters are rejected by validation', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->from(route('instructor.courses.index'))
        ->get(route('instructor.courses.index', [
            'status' => 'hacked',
            'review_status' => 'invalid',
            'sort' => 'DROP TABLE courses',
            'category_id' => 999999999,
        ]))
        ->assertRedirect(route('instructor.courses.index'))
        ->assertSessionHasErrors(['status', 'review_status', 'sort', 'category_id']);
});

test('empty states distinguish between no courses at all and no filter matches', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Chưa có khóa học nào')
        ->assertSee(route('instructor.courses.create'));

    Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa học Laravel',
    ]);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['q' => 'không tồn tại']))
        ->assertOk()
        ->assertSee('Không tìm thấy khóa học phù hợp')
        ->assertSee('Xóa bộ lọc');
});

test('owner can load private thumbnail of a published course on s3 disk while another instructor gets 404', function (): void {
    config(['course-basic.thumbnail_disk' => 'course_thumbnails_s3']);
    Storage::fake('course_thumbnails_s3');

    $instructor = User::factory()->instructor()->create();
    $otherInstructor = User::factory()->instructor()->create();

    $course = Course::factory()->for($instructor, 'instructor')->create();
    $path = app(CourseThumbnailStorage::class)->store(
        UploadedFile::fake()->image('cover.png'),
        (int) $instructor->id,
    );
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill([
        'thumbnail' => $path,
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee(route('instructor.courses.thumbnail', $course));

    $this->actingAs($instructor)
        ->get(route('instructor.courses.thumbnail', $course))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs($otherInstructor)
        ->get(route('instructor.courses.thumbnail', $course))
        ->assertNotFound();
});

test('course list executes a constant number of queries without n plus one', function (): void {
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    Course::factory()->count(2)->for($instructor, 'instructor')->for($category)->create();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($instructor)->get(route('instructor.courses.index'))->assertOk();
    $queriesForTwo = count(DB::getQueryLog());

    Course::factory()->count(4)->for($instructor, 'instructor')->for($category)->create();

    DB::flushQueryLog();
    $this->actingAs($instructor)->get(route('instructor.courses.index'))->assertOk();
    $queriesForSix = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesForSix)->toBe($queriesForTwo);
});
