<?php

use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Pages\RevenueStats;
use App\Filament\Pages\SystemStats;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/Checkout.php';
require_once __DIR__.'/../../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
});

test('admin login opens the requested dashboard and logout ends access to the announcement audit trail', function (): void {
    $admin = User::factory()->admin()->create(['password' => 'ValidPass123!']);
    $student = User::factory()->create();
    $dashboard = AdminDashboard::getUrl();
    $this->get($dashboard)->assertRedirectToRoute('filament.admin.auth.login');
    $this->get(route('filament.admin.auth.login'))->assertRedirectToRoute('login');
    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'ValidPass123!'])
        ->assertRedirect($dashboard);
    $this->get(route('filament.admin.home'))->assertRedirect($dashboard);
    $this->get($dashboard)->assertSee('Tạo thông báo toàn sàn');

    Livewire::test(AdminDashboard::class)->callAction('createAnnouncement', data: [
        'title' => 'Lịch bảo trì', 'message' => 'Bảo trì hệ thống lúc 20 giờ.',
    ])->assertNotified('Đã phát thông báo toàn sàn.');
    expect($student->notifications()->sole()->data)->toMatchArray([
        'title' => 'Lịch bảo trì', 'body' => 'Bảo trì hệ thống lúc 20 giờ.',
    ]);
    $log = route('filament.admin.pages.system-audit-log');
    $this->get($log)->assertSeeText(['admin.announcement', $admin->name]);
    $this->post(route('filament.admin.auth.logout'))->assertRedirect();
    $this->assertGuest();
    $this->get($log)->assertRedirectToRoute('filament.admin.auth.login');
});

/** @return array<string, string> */
function adminPageLinks(): array
{
    $finance = modelFixture('PayoutItem')['models'];
    $reviews = modelFixture('ReviewReport')['models'];
    $records = [
        'students' => $finance['User'], 'instructors' => $finance['Instructor'], 'instructor-balances' => $finance['Instructor'],
        'categories' => $finance['Category'], 'courses' => $reviews['Course'], 'orders' => $finance['Order'],
        'reviews' => $reviews['Review'], 'review-reports' => $reviews['ReviewReport'],
        'revenue-policies' => $finance['RevenuePolicy'], 'payouts' => $finance['Payout'],
    ];
    $links = [];

    foreach (Route::getRoutes() as $route) {
        if (! $route->named('filament.admin.*') || ! in_array('GET', $route->methods(), true)
            || $route->named('filament.admin.auth.login', 'filament.admin.home')) {
            continue;
        }

        $resource = str($route->getName())->beforeLast('.')->afterLast('.')->toString();
        $parameters = match ($route->parameterNames()) {
            ['record'] => ['record' => $records[$resource]],
            ['course'] => ['course' => $reviews['Course']->id],
            ['format'] => ['format' => 'xlsx'],
            [] => [],
        };
        if ($route->getName() === RevenueReportDetails::getRouteName()) {
            $parameters = ['from' => '2026-11-18', 'until' => '2026-11-18 23:59:59.999999'];
        }
        $links[$route->getName()] = route($route->getName(), $parameters);
    }

    return $links;
}

test('an active admin can open every report, list, form and record from its direct link', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $links = adminPageLinks();
    expect($links)->toHaveKey(AdminDashboard::getRouteName());
    foreach ($links as $url) {
        $this->get($url)->assertOk();
    }
});

test('every admin page denies direct links to a signed-in non-admin including valid record links', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]));
    $this->get(route('filament.admin.home'))->assertForbidden();
    foreach (adminPageLinks() as $url) {
        $this->get($url)->assertForbidden();
    }
})->with(['student', 'instructor']);

test('only the verified sale flows into dashboard exports, system totals, revenue details and enrollments', function (): void {
    configureTestCheckout();
    $admin = User::factory()->admin()->create();
    publishCheckoutPolicy($admin);
    $course = checkoutCourse();
    $payment = startCourseCheckout(User::factory()->create(), $course);
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    $pending = startCourseCheckout(User::factory()->create(), $course);
    $filters = ['categoryId' => $course->category_id, 'orderStatus' => 'paid', 'endDate' => now()->toDateString()];
    $print = route('filament.admin.dashboard.report', ['format' => 'print'] + $filters);
    $excel = route('filament.admin.dashboard.report', ['format' => 'xlsx'] + $filters);

    Livewire::actingAs($admin)->test(AdminDashboard::class)->set('filters', $filters)
        ->assertSee([$print, $excel])->call('clearFilters')->assertDontSee($print);
    $this->get($print)->assertSee([$course->category->name, '350.000'])->assertDontSee('700.000');
    $this->get($excel)->assertDownload()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    Livewire::withoutLazyLoading();
    $this->get(AdminDashboard::getUrl())->assertSee([RevenueStats::getUrl(), EnrollmentManagement::getUrl(), $payment->order->order_number]);
    $this->get(SystemStats::getUrl())->assertSeeTextInOrder(['Thanh toán đã xác minh', '1', '350.000 ₫']);
    $this->get(RevenueStats::getUrl())->assertSeeTextInOrder(['Thanh toán thành công đã xác minh', '350.000 ₫']);
    $this->get(RevenueReportDetails::getUrl(['from' => '2050-03-01', 'until' => '2050-03-01 23:59:59.999999']))
        ->assertSee([$payment->order->order_number, OrderResource::getUrl('view', ['record' => $payment->order])])
        ->assertDontSee($pending->order->order_number);
    $this->get(EnrollmentManagement::getUrl())->assertSeeTextInOrder(['Tổng số lượt ghi danh', '1', 'Học viên tham gia', '1'])
        ->assertSeeText($course->title);
});
