<?php

use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Instructors\Pages\EditInstructor;
use App\Filament\Resources\Instructors\Pages\ListInstructors;
use App\Filament\Resources\Instructors\Pages\ViewInstructor;
use App\Filament\Resources\ReviewReports\Pages\ListReviewReports;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Widgets\AdminKpiOverview;
use App\Filament\Widgets\AlertsGovernanceWidget;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\CategoryRevenueWidget;
use App\Filament\Widgets\CourseManagementOverview;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Filament\Widgets\TopRevenueCoursesWidget;
use App\Filament\Widgets\UserGrowthReportChartWidget;
use App\Filament\Widgets\UserRoleDistributionWidget;
use App\Filament\Widgets\UserStatsOverview;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

function failNextAdminQuery(string $fragment, int $driverCode = 2013): void
{
    Exceptions::fake();
    $failed = false;
    DB::connection()->beforeExecuting(function (string $sql, array $bindings) use ($fragment, $driverCode, &$failed): void {
        if ($failed || ! str_contains($sql, $fragment)) {
            return;
        }

        $failed = true;
        $cause = new PDOException('Internal database diagnostic');
        $cause->errorInfo = ['HY000', $driverCode, $cause->getMessage()];

        throw new QueryException('mysql', $sql, $bindings, $cause);
    });
}

test('a failed admin list shows an error and recovers on refresh', function (string $page, string $table, string $fixture, string $heading): void {
    $admin = User::factory()->admin()->create();
    $record = modelFixture($fixture)['root'];
    failNextAdminQuery("select count(*) as aggregate from `{$table}`");

    Livewire::actingAs($admin)->test($page)
        ->assertSeeText($heading)
        ->assertSeeText('Tải lại')
        ->assertSeeText('Vui lòng kiểm tra kết nối và tải lại trang.')
        ->assertDontSee('Internal database diagnostic')
        ->assertCanNotSeeTableRecords([$record])
        ->call('$refresh')
        ->assertDontSeeText($heading)
        ->assertCanSeeTableRecords([$record]);

    Exceptions::assertReported(QueryException::class);
})->with([
    'students' => [ListUsers::class, 'users', 'User', 'Không thể tải danh sách học viên.'],
    'instructors' => [ListInstructors::class, 'users', 'Instructor', 'Không thể tải danh sách giảng viên.'],
    'courses' => [ListCourses::class, 'courses', 'Course', 'Không thể tải danh sách khóa học.'],
    'reviews' => [ListReviews::class, 'reviews', 'Review', 'Không thể tải danh sách đánh giá.'],
    'reports' => [ListReviewReports::class, 'review_reports', 'ReviewReport', 'Không thể tải danh sách báo cáo vi phạm.'],
]);

test('a category tree query failure falls back to the searchable table', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    failNextAdminQuery('from `categories`');

    Livewire::actingAs($admin)->test(ListCategories::class)
        ->assertSeeText('Không thể hiển thị cây danh mục. Đang hiển thị dạng bảng.')
        ->assertCanSeeTableRecords([$category])
        ->searchTable($category->name)
        ->assertCanSeeTableRecords([$category])
        ->assertDontSeeText('Cây danh mục');

    Exceptions::assertReported(QueryException::class);
});

test('the category table reports a failed query separately from an empty catalog', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    failNextAdminQuery('select count(*) as aggregate from `categories`');

    Livewire::actingAs($admin)->withQueryParams(['view' => 'table'])->test(ListCategories::class)
        ->assertSeeText('Không thể tải danh sách danh mục.')
        ->assertCanNotSeeTableRecords([$category])
        ->call('$refresh')
        ->assertCanSeeTableRecords([$category]);

    Exceptions::assertReported(QueryException::class);
});

test('a course search timeout leaves zero results and keeps the search for retry', function (): void {
    $course = Course::factory()->create(['title' => 'Laravel Timeout']);
    $list = Livewire::actingAs(User::factory()->admin()->create())->test(ListCourses::class);
    failNextAdminQuery('select count(*) as aggregate from `courses`', 3024);

    $list->searchTable($course->title)
        ->assertSeeText('Truy vấn quá thời gian phản hồi. Vui lòng tải lại.')
        ->assertCanNotSeeTableRecords([$course])
        ->call('$refresh')
        ->assertSet('tableSearch', $course->title)
        ->assertCanSeeTableRecords([$course]);

    Exceptions::assertReported(QueryException::class);
});

test('a failing dashboard query leaves the other widgets visible', function (): void {
    $admin = User::factory()->admin()->create();
    failNextAdminQuery('from `payments`');

    $this->actingAs($admin)->get('/admin/admin-dashboard')
        ->assertSeeText('Không thể tải dữ liệu')
        ->assertSeeText('Cảnh báo vận hành & Nhật ký bảo mật')
        ->assertDontSeeText('Tổng tiền thanh toán xác minh');

    Exceptions::assertReported(QueryException::class);
});

test('a report widget distinguishes a query timeout from an empty result and retries on refresh', function (string $widget, string $fragment): void {
    Livewire::withoutLazyLoading();
    $admin = User::factory()->admin()->create();
    failNextAdminQuery($fragment, 3024);

    Livewire::actingAs($admin)->test($widget)
        ->assertSeeText('Không thể tải dữ liệu')
        ->assertSeeText('Truy vấn quá thời gian phản hồi. Vui lòng tải lại.')
        ->assertDontSeeText('Hệ thống đang hoạt động bình thường.')
        ->assertDontSeeText('Hệ thống đang vận hành ổn định')
        ->assertDontSee('Internal database diagnostic')
        ->call('$refresh')
        ->assertDontSeeText('Không thể tải dữ liệu');

    Exceptions::assertReported(QueryException::class);
})->with([
    'key metrics' => [AdminKpiOverview::class, 'from `payments`'],
    'operational alerts' => [AlertsGovernanceWidget::class, 'from `audit_logs`'],
    'urgent reports' => [AlertsWidget::class, 'from `review_reports`'],
    'recent orders' => [RecentOrdersWidget::class, 'from `orders`'],
    'dashboard chart' => [RevenueChartWidget::class, 'from `payments`'],
    'course totals' => [CourseManagementOverview::class, 'from `courses`'],
    'new users' => [UserStatsOverview::class, 'as students_count'],
    'registration trend' => [UserGrowthReportChartWidget::class, 'as students_count'],
    'role distribution' => [UserRoleDistributionWidget::class, 'as students_count'],
    'verified revenue' => [RevenueStatsOverview::class, 'from `payments`'],
    'revenue trend' => [RevenueReportChartWidget::class, 'from `payments`'],
    'top courses' => [TopRevenueCoursesWidget::class, 'from `payments`'],
    'categories' => [CategoryRevenueWidget::class, 'from `payments`'],
]);

test('account changes are rolled back and reported when the audit cannot be saved', function (string $page, string $role, string $status, string $action, array $data, string $message): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['role' => $role, 'status' => $status, 'remember_token' => 'existing-token']);
    failNextAdminQuery('insert into `audit_logs`');

    Livewire::actingAs($admin)->test($page)
        ->callTableAction($action, $user, data: $data)
        ->assertNotified($message);

    $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => $status, 'role' => $role, 'remember_token' => 'existing-token']);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $user->id]);
    Exceptions::assertReported(QueryException::class);
})->with([
    'lock student' => [ListUsers::class, 'student', 'active', 'lock', [], 'Không thể khóa tài khoản.'],
    'unlock student' => [ListUsers::class, 'student', 'locked', 'unlock', [], 'Không thể mở khóa tài khoản.'],
    'lock instructor' => [ListInstructors::class, 'instructor', 'active', 'lock', [], 'Không thể khóa tài khoản.'],
    'unlock instructor' => [ListInstructors::class, 'instructor', 'locked', 'unlock', [], 'Không thể mở khóa tài khoản.'],
    'change role' => [ListUsers::class, 'student', 'active', 'changeRole', ['role' => 'instructor'], 'Không thể cập nhật vai trò.'],
]);

test('a failed account update keeps the edit form open and rolls back profile and status changes', function (string $page, string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $form = Livewire::actingAs(User::factory()->admin()->create())
        ->test($page, ['record' => $user->id])
        ->fillForm(['name' => 'Tên mới', 'status' => 'locked']);
    failNextAdminQuery('insert into `audit_logs`', 1205);

    $form->call('save')
        ->assertNotified('Không thể cập nhật tài khoản.')
        ->assertNoRedirect()
        ->assertFormSet(['name' => 'Tên mới', 'status' => 'locked']);

    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name, 'status' => 'active']);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $user->id]);
    Exceptions::assertReported(QueryException::class);
})->with([
    'student' => [EditUser::class, 'student'],
    'instructor' => [EditInstructor::class, 'instructor'],
]);

test('a deleted account cannot be reactivated by saving an open profile', function (): void {
    $account = User::factory()->locked()->create();
    $form = Livewire::actingAs(User::factory()->admin()->create())
        ->test(EditUser::class, ['record' => $account->id])
        ->fillForm(['status' => 'active']);
    $account->delete();

    $form->call('save')->assertNotified('Lỗi: Tài khoản không tồn tại.')->assertNoRedirect();

    $this->assertSoftDeleted($account);
    $this->assertDatabaseHas('users', ['id' => $account->id, 'status' => 'locked']);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $account->id]);
});

test('a role change is forbidden if the admin loses permission while the form is open', function (): void {
    $student = User::factory()->create();
    $list = Livewire::actingAs(User::factory()->admin()->create())
        ->test(ListUsers::class)
        ->mountTableAction('changeRole', $student)
        ->setTableActionData(['role' => 'instructor']);
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'users.change-role')->delete();

    $list->callMountedTableAction()->assertForbidden();

    $this->assertDatabaseHas('users', ['id' => $student->id, 'role' => 'student']);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $student->id, 'action' => 'user.role_changed']);
});

test('an account deleted while the unlock confirmation is open stays locked', function (string $page, string $role): void {
    $account = User::factory()->locked()->create(['role' => $role]);
    $view = Livewire::actingAs(User::factory()->admin()->create())
        ->test($page, ['record' => $account->id])
        ->mountAction('unlockAccount');
    $account->delete();

    $view->callMountedAction()->assertNotified('Lỗi: Tài khoản không tồn tại.');
    if ($role === 'instructor') {
        $view->assertSchemaComponentStateSet('total_revenue', '—', 'infolist');
    }

    $this->assertSoftDeleted($account);
    $this->assertDatabaseHas('users', ['id' => $account->id, 'status' => 'locked']);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $account->id]);
})->with([
    'student' => [ViewUser::class, 'student'],
    'instructor' => [ViewInstructor::class, 'instructor'],
]);

test('the account table warns when the selected account disappears before confirmation', function (string $page, string $role): void {
    $account = User::factory()->locked()->create(['role' => $role]);
    $list = Livewire::actingAs(User::factory()->admin()->create())
        ->test($page)
        ->mountTableAction('unlock', $account);
    $account->delete();

    $list->callMountedTableAction()->assertNotified('Lỗi: Tài khoản không tồn tại.');

    $this->assertDatabaseHas('users', ['id' => $account->id, 'status' => 'locked']);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $account->id]);
})->with([
    'student' => [ListUsers::class, 'student'],
    'instructor' => [ListInstructors::class, 'instructor'],
]);

test('the course table warns when a draft is deleted during approval', function (): void {
    $submission = modelFixture('CourseSubmission')['root'];
    $course = $submission->course;
    $list = Livewire::actingAs(User::factory()->admin()->create())
        ->test(ListCourses::class)
        ->mountTableAction('approve', $course);
    $course->delete();
    Notification::fake();

    $list->callMountedTableAction()->assertNotified('Khóa học không còn tồn tại hoặc đã thay đổi.');

    $this->assertDatabaseHas('course_submissions', ['id' => $submission->id, 'status' => 'pending', 'reviewed_by' => null]);
    $this->assertSoftDeleted($course);
    Notification::assertNothingSent();
});

test('a course stays published if the unpublication audit fails', function (): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id, 'published_at' => now()])->save();
    failNextAdminQuery('insert into `audit_logs`');

    Livewire::actingAs($admin)->test(ListCourses::class)
        ->callTableAction('unpublish', $course)
        ->assertNotified('Không thể gỡ xuất bản khóa học.')
        ->assertNotNotified('Gỡ xuất bản khóa học thành công.');

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'published', 'published_revision_id' => $revision->id]);
    $this->assertDatabaseMissing('audit_logs', ['course_id' => $course->id, 'action' => 'course.unpublished']);
    Exceptions::assertReported(QueryException::class);
});

test('a failed review removal keeps the review visible and its report pending', function (bool $details): void {
    $report = modelFixture('ReviewReport')['root'];
    $review = $report->review;
    Livewire::actingAs(User::factory()->admin()->create());
    $component = $details ? Livewire::test(ViewReview::class, ['record' => $review->id]) : Livewire::test(ListReviews::class);
    failNextAdminQuery('insert into `audit_logs`');

    $component->callAction($details ? 'delete_review' : TestAction::make('delete_review')->table($review))
        ->assertNotified('Không thể gỡ đánh giá.')
        ->assertNotNotified('Đã xóa review vi phạm thành công.');

    $this->assertDatabaseHas('reviews', ['id' => $review->id, 'status' => 'published', 'deleted_at' => null]);
    $this->assertDatabaseHas('review_reports', ['id' => $report->id, 'status' => 'pending', 'resolved_by' => null]);
    Exceptions::assertReported(QueryException::class);
})->with(['list' => false, 'details' => true]);

test('a failed review update rolls back both the moderation decision and its audit entry', function (): void {
    $report = modelFixture('ReviewReport')['root'];
    $admin = User::factory()->admin()->create();
    failNextAdminQuery('update `reviews`');

    Livewire::actingAs($admin)->test(ListReviewReports::class)
        ->callAction(TestAction::make('resolve_remove')->table($report), data: ['resolution' => 'Spam'])
        ->assertNotified('Không thể xử lý báo cáo.')
        ->assertNotNotified('Xử lý báo cáo thành công.');

    $this->assertDatabaseHas('reviews', ['id' => $report->review_id, 'status' => 'published', 'deleted_at' => null]);
    $this->assertDatabaseHas('review_reports', ['id' => $report->id, 'status' => 'pending', 'resolution' => null]);
    $this->assertDatabaseMissing('audit_logs', ['report_id' => $report->id, 'action' => 'review.report.resolved']);
    Exceptions::assertReported(QueryException::class);
});
