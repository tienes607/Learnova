<?php

use App\Filament\Widgets\SystemStatsOverview;
use App\Models\Payment;
use App\Models\User;
use App\Services\AdminSystemStatsMetrics;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\travelTo;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('the system report separates settled payments, manual adjustments and reversals', function (): void {
    Livewire::withoutLazyLoading();
    travelTo('2026-12-01 03:20:00');
    $fixture = modelFixture('FinancialAdjustment');
    $order = $fixture['models']['Order'];
    Payment::factory()->forOrder($order)->failed()->create();
    Payment::factory()->forOrder($order)->create([
        'status' => 'succeeded',
        'provider_transaction_id' => (string) Str::uuid(),
        'verification_source' => 'ipn',
        'verified_at' => now(),
        'succeeded_at' => now(),
    ]);

    $refund = $fixture['root']->replicate()->forceFill([
        'idempotency_key' => (string) Str::uuid(),
        'kind' => 'manual',
        'basis_delta' => '-2.00',
        'instructor_delta' => '-2.00',
    ]);
    $refund->saveOrFail();
    $refund->replicate()->forceFill([
        'idempotency_key' => (string) Str::uuid(),
        'kind' => 'reversal',
        'reverses_id' => $refund->id,
        'basis_delta' => '2.00',
        'instructor_delta' => '2.00',
    ])->saveOrFail();

    $this->actingAs($fixture['models']['Admin'])
        ->get('/admin/reports/system')
        ->assertOk()
        ->assertSeeText('10:20 01/12/2026')
        ->assertSeeTextInOrder([
            'Tổng quan vận hành', 'Người dùng', '3', 'Khóa học', '1', 'Đơn hàng', '1',
            'Thanh toán và điều chỉnh', 'Thanh toán đã xác minh', '1', '5 ₫',
            'Điều chỉnh thủ công', '1', '-2 ₫', 'Đảo điều chỉnh', '1', '2 ₫',
            'Xem thống kê doanh thu',
        ]);
});

test('system totals and their timestamp use the same five minute cache', function (): void {
    travelTo('2026-12-01 03:20:00');
    $report = app(AdminSystemStatsMetrics::class);
    $initial = $report->getMetrics();
    User::factory()->create();

    $this->travel(4)->minutes();
    expect($report->getMetrics())->toBe($initial);

    $this->travel(1)->minute();
    $updated = $report->getMetrics();
    expect($updated['total_users'])->toBe($initial['total_users'] + 1);
    expect($updated['generated_at'])->toBe(now()->timestamp);
});

test('system totals are scoped to the selected dates even when unfiltered totals are cached', function (): void {
    travelTo('2030-02-03 12:00:00');
    $fixture = modelFixture('FinancialAdjustment');
    $fixture['models']['Course']->forceFill(['created_at' => '2030-02-03 09:00:00'])->saveOrFail();
    $fixture['models']['Payment']->forceFill(['succeeded_at' => now(), 'verified_at' => now()])->saveOrFail();
    $fixture['root']->replicate()->forceFill([
        'idempotency_key' => (string) Str::uuid(),
        'kind' => 'manual',
        'basis_delta' => '-2.00',
        'instructor_delta' => '-2.00',
        'effective_at' => '2030-02-02 09:00:00',
    ])->saveOrFail();
    $metrics = app(AdminSystemStatsMetrics::class);
    $metrics->getMetrics();

    $today = $metrics->getMetrics(['startDate' => '2030-02-03', 'endDate' => '2030-02-03']);
    $yesterday = $metrics->getMetrics(['startDate' => '2030-02-02', 'endDate' => '2030-02-02']);

    expect($today['total_courses'])->toBe(1)
        ->and($today['total_orders'])->toBe(0)
        ->and($today['verified_payment_count'])->toBe(1)
        ->and($today['manual_adjustment_count'])->toBe(0)
        ->and($yesterday['total_courses'])->toBe(0)
        ->and($yesterday['verified_payment_count'])->toBe(0)
        ->and($yesterday['manual_adjustment_count'])->toBe(1);
});

test('system payment totals keep every dong when the decimal sum exceeds floating point precision', function (): void {
    $order = modelFixture('Order')['root'];
    $order->forceFill(['list_price' => '9007199254740993.00', 'amount' => '9007199254740993.00'])->saveOrFail();
    $payment = Payment::factory()->forOrder($order)->create([
        'status' => 'succeeded',
        'provider_transaction_id' => (string) Str::uuid(),
        'verification_source' => 'query',
        'verified_at' => now(),
        'succeeded_at' => now(),
    ]);
    $order->forceFill(['status' => 'paid', 'settled_payment_id' => $payment->id, 'paid_at' => now()])->saveOrFail();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(SystemStatsOverview::class)
        ->assertSee('9.007.199.254.740.993 ₫');
});

test('an admin can retry an unavailable system report without seeing false zero totals', function (): void {
    $admin = User::factory()->admin()->create();
    $this->mock(AdminSystemStatsMetrics::class)
        ->shouldReceive('getMetrics')
        ->andThrow(new QueryException('mysql', 'select 1', [], new RuntimeException('Query timed out')));

    $widget = Livewire::actingAs($admin)->test(SystemStatsOverview::class)
        ->assertSee('Không thể tải thống kê hệ thống.')
        ->assertSee('Tải lại báo cáo')
        ->assertDontSee('0 ₫');

    $this->app->instance(AdminSystemStatsMetrics::class, new AdminSystemStatsMetrics);
    $widget->call('$refresh')
        ->assertDontSee('Không thể tải thống kê hệ thống.')
        ->assertSee('Thanh toán đã xác minh')
        ->assertSee('0 ₫');
});

test('non-admins cannot open the system report', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get('/admin/reports/system')
        ->assertForbidden();
})->with(['student', 'instructor']);
