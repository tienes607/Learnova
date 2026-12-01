<?php

use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Models\Payment;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\travelTo;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the revenue report with the recent thirty day default', function (): void {
    Livewire::withoutLazyLoading();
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

    $this->get(RevenueReportDetails::getUrl(['from' => '2026-11-20', 'until' => '2026-11-21 23:59:59.999999'], panel: 'admin'))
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

    $this->actingAs($admin);
    $this->get($stats[0]->getUrl())
        ->assertSee($order->order_number)
        ->assertSee(OrderResource::getUrl('view', ['record' => $order], panel: 'admin'))
        ->assertDontSee('Hoàn tiền một phần')
        ->assertDontSee('duplicate-settlement')
        ->assertDontSee($outsideFixture['models']['Order']->order_number);
    $this->get($stats[1]->getUrl())
        ->assertSee('Hoàn tiền một phần')
        ->assertDontSee('Giao dịch thành công đã xác minh');
    $this->get($stats[2]->getUrl())
        ->assertSee($payment->provider_transaction_id)
        ->assertSee('Hoàn tiền một phần');
    expect($stats[3]->getUrl())->toBe($stats[0]->getUrl());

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
    expect($data['datasets'][2]['data'])->toBe([0.0, 3.0]);
    $this->get($data['detailsUrl'].'?'.http_build_query($data['periods'][0]))
        ->assertSee('Không có giao dịch hoặc điều chỉnh phù hợp trong kỳ này.');
});

test('admins can regroup revenue while refunds stay in their effective period', function (): void {
    $models = modelFixture('FinancialAdjustment')['models'];
    DB::table('payments')->where('id', $models['Payment']->id)->update([
        'verified_at' => '2017-12-31 10:00:00',
        'succeeded_at' => '2017-12-31 10:00:00',
    ]);
    DB::table('financial_adjustments')->where('id', $models['FinancialAdjustment']->id)->update([
        'kind' => 'manual',
        'platform_delta' => '-2.00',
        'basis_delta' => '-2.00',
        'approved_at' => '2018-01-02 10:00:00',
        'effective_at' => '2018-01-02 10:00:00',
    ]);

    $chart = Livewire::actingAs($models['Admin'])->withoutLazyLoading()->test(RevenueReportChartWidget::class, [
        'pageFilters' => ['startDate' => '2017-12-31', 'endDate' => '2018-01-02'],
    ])->assertSee('Theo năm');

    foreach ([
        'year' => [['2017', '2018'], [5, 0], [0, -2], [5, -2]],
        'month' => [['12/2017', '01/2018'], [5, 0], [0, -2], [5, -2]],
        'week' => [['25/12/2017', '01/01/2018'], [5, 0], [0, -2], [5, -2]],
        'day' => [['31/12/2017', '01/01/2018', '02/01/2018'], [5, 0, 0], [0, 0, -2], [5, 0, -2]],
    ] as $grouping => [$labels, $payments, $adjustments, $totals]) {
        $chart->set('filter', $grouping)
            ->assertDispatched('updateChartData', static fn (string $event, array $params): bool => $params['data']['labels'] === $labels
                && $params['data']['datasets'][0]['data'] == $payments
                && $params['data']['datasets'][1]['data'] == $adjustments
                && $params['data']['datasets'][2]['data'] == $totals);
    }

    $chart->set('filter', 'year')
        ->assertDispatched('updateChartData', static fn (string $event, array $params): bool => $params['data']['periods'] === [
            ['from' => '2017-12-31', 'until' => '2017-12-31 23:59:59.999999'],
            ['from' => '2018-01-01', 'until' => '2018-01-02 23:59:59.999999'],
        ]);
});

test('revenue details reject an invalid period or transaction type', function (array $overrides): void {
    $url = RevenueReportDetails::getUrl(array_merge([
        'from' => '2026-11-20',
        'until' => '2026-11-21 23:59:59.999999',
    ], $overrides), panel: 'admin');

    $this->actingAs(User::factory()->admin()->create())->get($url)->assertNotFound();
})->with([
    'reversed dates' => [['from' => '2026-11-22']],
    'unknown type' => [['type' => 'fees']],
]);

test('revenue report groups long date ranges by month', function (): void {
    travelTo('2026-11-30 12:00:00');

    expect(RevenueReportDateRange::grouping(
        now()->subMonths(7)->startOfDay(),
        now()->endOfDay(),
    ))->toBe('month');
});
