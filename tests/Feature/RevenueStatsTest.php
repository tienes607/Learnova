<?php

use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Models\Payment;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the revenue report with the recent thirty day default', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get('/admin/reports/revenue')
        ->assertOk()
        ->assertSee('Thống kê doanh thu')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->assertSee('Khoảng nhanh')
        ->assertSee('Tổng quan doanh thu')
        ->assertSee('Thanh toán thành công đã xác minh');
});

test('students cannot view the revenue report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/reports/revenue')
        ->assertForbidden();
});

test('revenue report counts settled verified payments once and separates approved adjustments', function (): void {
    travelTo('2026-11-30 12:00:00');

    $fixture = modelFixture('RevenueAllocation');
    $payment = $fixture['models']['Payment'];
    $order = $fixture['models']['Order'];
    $allocation = $fixture['models']['RevenueAllocation'];
    $admin = $fixture['models']['Admin'];

    DB::table('payments')->where('id', $payment->id)->update([
        'verified_at' => '2026-11-21 08:00:00.000000',
        'succeeded_at' => '2026-11-21 08:00:00.000000',
    ]);

    DB::table('financial_adjustments')->insert([
        'allocation_id' => $allocation->id,
        'reverses_id' => null,
        'idempotency_key' => 'refund-'.Str::uuid(),
        'kind' => 'manual',
        'instructor_delta' => '-1.00',
        'platform_delta' => '-1.00',
        'basis_delta' => '-2.00',
        'gateway_fee_delta' => '0.00',
        'reason' => 'Hoàn tiền một phần',
        'approved_by' => $admin->id,
        'approved_at' => '2026-11-21 08:00:00.000000',
        'effective_at' => '2026-11-21 08:00:00.000000',
        'evidence_key' => 'test/refund.pdf',
        'evidence_hash' => str_repeat('e', 64),
        'created_at' => '2026-11-21 08:00:00.000000',
    ]);

    Payment::factory()->forOrder($order)->create([
        'status' => 'succeeded',
        'provider_transaction_id' => 'duplicate-settlement',
        'verified_at' => '2026-11-21 08:00:00.000000',
        'succeeded_at' => '2026-11-21 08:00:00.000000',
        'verification_source' => 'query',
    ]);

    $outsideFixture = modelFixture('RevenueAllocation');
    DB::table('payments')->where('id', $outsideFixture['models']['Payment']->id)->update([
        'verified_at' => '2026-11-19 08:00:00.000000',
        'succeeded_at' => '2026-11-19 08:00:00.000000',
    ]);

    $overview = new class extends RevenueStatsOverview
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };
    $overview->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $stats = $overview->exposedStats();

    expect($stats[0]->getValue())->toBe('5 ₫');
    expect($stats[1]->getValue())->toBe('-2 ₫');
    expect($stats[2]->getValue())->toBe('3 ₫');
    expect($stats[3]->getValue())->toBe('1');

    $chart = new class extends RevenueReportChartWidget
    {
        /**
         * @return array<string, mixed>
         */
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $chart->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $data = $chart->exposedData();

    expect($data['labels'])->toBe(['20/11', '21/11']);
    expect($data['datasets'][0]['data'])->toBe([0.0, 5.0]);
    expect($data['datasets'][1]['data'])->toBe([0.0, -2.0]);
});

test('revenue report groups long date ranges by month', function (): void {
    travelTo('2026-11-30 12:00:00');

    expect(RevenueReportDateRange::grouping(
        now()->subMonths(7)->startOfDay(),
        now()->endOfDay(),
    ))->toBe('month');
});
