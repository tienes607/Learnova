<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

/** @return array<string, string> */
function protectedAdminPages(): array
{
    $pages = [];
    foreach (Route::getRoutes() as $route) {
        if (! $route->named('filament.admin.*') || $route->named('filament.admin.auth.*') || ! in_array('GET', $route->methods(), true)) {
            continue;
        }

        $parameters = array_intersect_key(
            ['record' => 1, 'course' => 1, 'format' => 'print'],
            array_flip($route->parameterNames()),
        );
        $pages[$route->getName()] = route($route->getName(), $parameters);
    }

    return $pages;
}

test('guests must sign in before opening any protected admin page', function (): void {
    $pages = protectedAdminPages();
    expect($pages)->toHaveKey('filament.admin.pages.admin-dashboard');

    foreach ($pages as $url) {
        $this->get($url)->assertRedirectToRoute('filament.admin.auth.login');
    }
});

test('a locked admin cannot follow direct links to any admin page or report', function (): void {
    $this->actingAs(User::factory()->admin()->locked()->create());

    foreach (protectedAdminPages() as $url) {
        $this->get($url)->assertForbidden();
    }
});

test('revoking a management permission immediately blocks its admin pages in the same session', function (string $permission, array $pages): void {
    $this->withoutVite();
    $this->actingAs(User::factory()->admin()->create());
    foreach ($pages as $page) {
        $this->get(route('filament.admin.'.$page))->assertOk();
    }

    DB::table('role_permissions')->where('role', 'admin')->where('permission', $permission)->delete();

    foreach ($pages as $page) {
        $this->get(route('filament.admin.'.$page))->assertForbidden();
    }
    $this->get(route('filament.admin.pages.admin-dashboard'))->assertOk();
})->with([
    'accounts' => ['users.manage', [
        'resources.students.index', 'resources.students.create', 'resources.instructors.index', 'resources.instructors.create',
    ]],
    'categories' => ['categories.manage', ['resources.categories.index', 'resources.categories.create']],
    'courses' => ['courses.manage', ['resources.courses.index']],
    'orders and payments' => ['orders.manage', ['resources.orders.index', 'pages.sales.vnpay-payments']],
    'moderation' => ['reviews.manage', ['resources.reviews.index', 'resources.review-reports.index']],
    'policies' => ['revenue-policies.manage', [
        'resources.revenue.revenue-policies.index', 'resources.revenue.revenue-policies.create',
    ]],
    'disbursements' => ['payouts.manage', [
        'resources.instructor-balances.index', 'resources.revenue.payouts.index', 'pages.finance.cash-flow',
    ]],
    'reports and audit log' => ['reports.view', [
        'pages.system-stats', 'pages.user-stats', 'pages.course-stats', 'pages.review-stats', 'pages.revenue-stats', 'pages.system-audit-log',
    ]],
]);

test('signing out of the admin panel ends access to previously opened financial records', function (): void {
    $models = modelFixture('PayoutItem')['models'];
    $url = route('filament.admin.resources.revenue.payouts.view', $models['Payout']);
    $this->actingAs($models['Admin'])->get($url)
        ->assertSeeText($models['Payout']->payout_number)
        ->assertSeeText($models['Order']->order_number);

    $this->post(route('filament.admin.auth.logout'))->assertRedirect();

    $this->assertGuest();
    $this->get($url)->assertRedirectToRoute('filament.admin.auth.login')
        ->assertDontSee($models['Payout']->payout_number);
});
