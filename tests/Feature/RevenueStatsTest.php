<?php

use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Pages\RevenueStats;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use App\Filament\Widgets\BusinessPerformanceOverview;
use App\Filament\Widgets\CategoryRevenueWidget;
use App\Filament\Widgets\CheckoutFunnelWidget;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Filament\Widgets\TopRevenueCoursesWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Review;
use App\Models\User;
use App\Services\AdminDashboardMetrics;
use App\Services\AdminSystemStatsMetrics;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

use function Pest\Laravel\travelTo;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the revenue report with the recent thirty day default', function (): void {
    Livewire::withoutLazyLoading();
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)
        ->get('/admin/reports/revenue')
        ->assertOk()
        ->assertSee('Thống kê doanh thu')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->assertSee('Khoảng thời gian')
        ->assertSee('Tổng quan doanh thu')
        ->assertSee('Hiệu quả kinh doanh')
        ->assertSee('Hành trình thanh toán')
        ->assertSee('Thanh toán thành công đã xác minh')
        ->assertSee('Giá trị giao dịch trung bình')
        ->assertSee('Người mua')
        ->assertSee('Khóa học bán được')
        ->assertSee('Giảng viên có doanh số')
        ->assertSee('Top 10 khóa học theo doanh thu')
        ->assertSee('Doanh thu theo danh mục');

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $linkedLabels = $xpath->query('//a[@href and contains(@class, "fi-wi-stats-overview-stat")]//span[@class="fi-wi-stats-overview-stat-label"]');

    expect(collect($linkedLabels)->map(fn (DOMElement $label): string => trim($label->textContent))->all())
        ->toEqualCanonicalizing([
            'Thanh toán thành công đã xác minh',
            'Hoàn tiền / điều chỉnh',
            'Tổng sau điều chỉnh trong kỳ',
            'Giao dịch thành công',
            'Hoàn tiền ngoài hệ thống',
        ]);
});

test('reversed revenue dates keep the last valid report and allow a same-day correction', function (): void {
    travelTo('2026-11-30 12:00:00');
    $page = Livewire::actingAs(User::factory()->admin()->create())->test(RevenueStats::class)
        ->set('filters.startDate', '2026-11-12')
        ->set('filters.endDate', '2026-11-20')
        ->set('filters.endDate', '2026-11-11')
        ->assertHasErrors('filters.endDate')
        ->assertSee('Chọn khoảng thời gian hợp lệ.')
        ->assertSet('filters.startDate', '2026-11-12')
        ->assertSet('filters.endDate', '2026-11-20');

    expect(session($page->instance()->getFiltersSessionKey())['endDate'])->toBe('2026-11-20');
    $page->set('filters.endDate', '2026-11-12')
        ->assertHasNoErrors()
        ->assertSet('filters.endDate', '2026-11-12');
});

test('an invalid revenue range from the URL cannot reach the widgets or persist in the session', function (string $endDate): void {
    travelTo('2026-11-30 12:00:00');
    $filters = ['startDate' => '2026-11-20', 'endDate' => $endDate];
    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->withQueryParams(['filters' => $filters])
        ->test(RevenueStats::class)
        ->assertHasErrors('filters.endDate')
        ->assertSee('Chọn khoảng thời gian hợp lệ.')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->assertSet('filters.startDate', null)
        ->assertSet('filters.endDate', null);

    expect(session($page->instance()->getFiltersSessionKey())['startDate'] ?? null)->toBeNull();
    expect(fn () => RevenueReportDateRange::fromFilters($filters))->toThrow(ValidationException::class);
})->with(['reversed dates' => '2026-11-19', 'invalid calendar date' => '2026-11-31']);

test('a reversed revenue URL restores a previously valid report period from the session', function (): void {
    travelTo('2026-11-30 12:00:00');
    $admin = User::factory()->admin()->create();
    $report = Livewire::actingAs($admin)->test(RevenueStats::class)
        ->set('filters.startDate', '2026-11-01')
        ->set('filters.endDate', '2026-11-10');

    Livewire::withQueryParams(['filters' => ['startDate' => '2026-11-20', 'endDate' => '2026-11-15']])
        ->test(RevenueStats::class)
        ->assertHasErrors('filters.endDate')
        ->assertSet('filters.startDate', '2026-11-01')
        ->assertSet('filters.endDate', '2026-11-10');

    expect(session($report->instance()->getFiltersSessionKey())['endDate'])->toBe('2026-11-10');
});

test('the revenue report recovers from invalid dates saved before validation was enabled', function (): void {
    travelTo('2026-11-30 12:00:00');
    $admin = User::factory()->admin()->create();
    $key = Livewire::actingAs($admin)->test(RevenueStats::class)->instance()->getFiltersSessionKey();
    session()->put($key, ['startDate' => '2026-11-20', 'endDate' => '2026-11-10']);

    Livewire::test(RevenueStats::class)
        ->assertHasErrors('filters.endDate')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.');
    Livewire::test(RevenueStats::class)->assertHasNoErrors();
});

test('students cannot view the revenue report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/reports/revenue')
        ->assertForbidden();

    $this->get(RevenueReportDetails::getUrl(['from' => '2026-11-20', 'until' => '2026-11-21 23:59:59.999999'], panel: 'admin'))
        ->assertForbidden();

    foreach ([BusinessPerformanceOverview::class, CheckoutFunnelWidget::class, TopRevenueCoursesWidget::class, CategoryRevenueWidget::class] as $widget) {
        Livewire::actingAs($student)->withoutLazyLoading()->test($widget)->assertForbidden();
    }
});

test('business performance compares equivalent periods and counts orders once across payment attempts', function (): void {
    travelTo('2026-11-21 12:00:00');
    $models = modelFixture('FinancialAdjustment')['models'];
    $models['FinancialAdjustment']->forceFill(['gateway_fee_delta' => 1])->saveOrFail();
    Payment::factory()->forOrder($models['Order'])->failed()->create();
    modelFixture('Payment');
    modelFixture('Order');
    $foreign = modelFixture('Payment')['root'];
    $foreign->forceFill(['environment' => 'production'])->saveOrFail();
    modelFixture('RevenueAllocation')['models']['Payment']->forceFill([
        'environment' => 'production', 'succeeded_at' => '2026-11-17 23:59:59.999999',
    ])->saveOrFail();
    $baseline = modelFixture('RevenueAllocation')['models'];
    $baseline['Payment']->forceFill(['succeeded_at' => '2026-11-17 23:59:59.999999'])->saveOrFail();
    $baseline['Order']->forceFill(['created_at' => '2026-11-17 22:00:00', 'expires_at' => '2026-11-17 23:00:00'])->saveOrFail();
    $filters = ['startDate' => '2026-11-18', 'endDate' => '2026-11-18'];
    $report = app(RevenueReportMetrics::class);
    $range = RevenueReportDateRange::fromFilters($filters);
    expect($report->checkoutFunnel(...$range))->toMatchArray(['orders' => 3, 'started' => 2, 'paid' => 1, 'granted' => 0]);
    expect($report->performance(...$range))->toMatchArray([
        'sales' => '5', 'previous_sales' => '5', 'platform' => '0', 'incomplete' => 0,
        'orders' => 3, 'started' => 2, 'paid' => 1, 'abandoned' => 1,
    ]);
    Livewire::actingAs($models['Admin'])->withoutLazyLoading()->test(BusinessPerformanceOverview::class, ['pageFilters' => $filters])
        ->assertSeeText(['17/11/2026', '50,0%', '33,3%', 'Nền tảng thực nhận', '0 ₫']);
    modelFixture('RevenueAllocation');
    expect($report->performance(...$range))->toMatchArray(['sales' => '10', 'platform' => null, 'incomplete' => 1]);
    Livewire::test(BusinessPerformanceOverview::class, ['pageFilters' => $filters])
        ->assertSeeText(['100,0%', '1 giao dịch thiếu phí']);
});

test('platform earnings deduct a shared gateway fee once and include dated corrections only once', function (): void {
    travelTo('2026-11-21 12:00:00');
    $models = modelFixture('RevenueAllocation')['models'];
    $models['RevenueAllocation']->forceFill([
        'gateway_fee_amount' => 1, 'fee_before_split' => 1, 'instructor_amount' => 3,
        'platform_amount' => 1, 'rounding_delta' => '0.200000',
    ])->saveOrFail();
    foreach (['2026-11-18', '2026-11-19'] as $date) {
        $models['RevenueAllocation']->adjustments()->forceCreate([
            'idempotency_key' => (string) Str::uuid(), 'kind' => 'manual', 'instructor_delta' => 0,
            'platform_delta' => -1, 'basis_delta' => -1, 'gateway_fee_delta' => 0, 'reason' => 'Giảm phí nền tảng',
            'approved_by' => $models['Admin']->id, 'approved_at' => $date, 'effective_at' => $date,
            'evidence_key' => 'proof/'.$date, 'evidence_hash' => str_repeat('e', 64),
        ]);
    }

    $metrics = app(RevenueReportMetrics::class);
    $start = now()->parse('2026-11-18');
    expect($metrics->performance($start, $start->copy()->endOfDay()))->toMatchArray(['sales' => '5', 'platform' => '0'])
        ->and($metrics->performance($start, now()))->toMatchArray(['sales' => '5', 'platform' => '-1']);
});

test('all time includes abandoned orders before the first payment', function (): void {
    travelTo('2026-11-21 12:00:00');
    modelFixture('Order');
    $range = RevenueReportDateRange::fromFilters(['period' => 'all_time']);
    expect(app(RevenueReportMetrics::class)->performance(...$range))
        ->toMatchArray(['orders' => 1, 'abandoned' => 1, 'started' => 0, 'paid' => 0]);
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

    foreach ([TopRevenueCoursesWidget::class => $fixture['models']['Course'], CategoryRevenueWidget::class => $fixture['models']['Category']] as $widget => $record) {
        Livewire::actingAs($admin)->withoutLazyLoading()->test($widget, ['pageFilters' => $overview->pageFilters])
            ->assertCountTableRecords(1)
            ->assertTableColumnStateSet('payment_total', '5.00', $record);
    }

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
        ->assertSeeHtml('data-panel-back')
        ->assertSeeText('Quay lại thống kê')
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

test('revenue and adjustments include only VNPAY settlements in the current environment', function (): void {
    travelTo('2026-11-20 12:00:00');
    $orders = [];
    foreach ([['vnpay', 'sandbox', 1], ['vnpay', 'production', 2], ['momo', 'sandbox', 3], ['momo', 'production', 4]] as [$provider, $environment, $refund]) {
        $models = modelFixture('FinancialAdjustment')['models'];
        $models['Payment']->forceFill(compact('provider', 'environment'))->saveOrFail();
        $models['FinancialAdjustment']->forceFill([
            'kind' => 'manual', 'instructor_delta' => -$refund, 'basis_delta' => -$refund,
        ])->saveOrFail();
        $orders[$provider][$environment] = $models['Order']->id;
    }

    $mismatched = modelFixture('FinancialAdjustment')['models'];
    $mismatched['Payment']->forceFill(['amount' => 6])->saveOrFail();
    $mismatched['FinancialAdjustment']->forceFill(['kind' => 'manual', 'instructor_delta' => -1, 'basis_delta' => -1])->saveOrFail();

    $report = app(RevenueReportMetrics::class);
    $filters = ['startDate' => '2026-11-18', 'endDate' => '2026-11-18'];
    [$start, $end] = RevenueReportDateRange::fromFilters($filters);
    foreach (['testing' => ['sandbox', -1], 'production' => ['production', -2]] as $appEnvironment => [$environment, $adjustment]) {
        $this->app->detectEnvironment(fn (): string => $appEnvironment);
        expect($report->summary($start, $end))->toMatchArray([
            'payment_count' => 1, 'payment_total' => 5.0, 'adjustment_total' => (float) $adjustment,
        ]);
        expect($report->trend($start, $end, 'day'))->toMatchArray(['payments' => [5.0], 'adjustments' => [(float) $adjustment]]);
        expect($report->detailRows($start, $end, 'all')->get()->pluck('order_id')->all())
            ->toBe([$orders['vnpay'][$environment], $orders['vnpay'][$environment]]);
        expect(app(AdminDashboardMetrics::class)->summary($filters))->toMatchArray(['verifiedRevenue' => 5, 'adjustments' => $adjustment]);
        expect(app(AdminSystemStatsMetrics::class)->getMetrics())->toMatchArray([
            'verified_payment_count' => 1, 'manual_adjustment_total' => $adjustment.'.00',
        ]);
    }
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
    'missing start' => [['from' => '']],
    'impossible calendar date' => [['from' => '2026-02-29']],
    'missing end' => [['until' => '']],
    'unknown type' => [['type' => 'fees']],
]);

test('revenue report groups long date ranges by month', function (): void {
    travelTo('2026-11-30 12:00:00');

    expect(RevenueReportDateRange::grouping(
        now()->subMonths(7)->startOfDay(),
        now()->endOfDay(),
    ))->toBe('month');
});

test('course rankings and category totals reflect verified sales at purchase time', function (): void {
    travelTo('2019-03-12 10:00:00');
    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create();
    $instructor = User::factory()->instructor()->create();
    $programming = Category::factory()->create(['name' => 'Lập trình']);
    $design = Category::factory()->create(['name' => 'Thiết kế']);
    $courses = [];
    $settle = function (Course $course, User $buyer): void {
        $order = Order::factory()->forCourse($course, $buyer)->create();
        $payment = Payment::factory()->forOrder($order)->create([
            'status' => 'succeeded',
            'provider_transaction_id' => (string) Str::uuid(),
            'verification_source' => 'ipn',
            'verified_at' => now(),
            'succeeded_at' => now(),
        ]);
        $order->forceFill(['status' => 'paid', 'settled_payment_id' => $payment->id, 'paid_at' => now()])->saveOrFail();
    };

    foreach (range(1, 11) as $index) {
        $course = Course::factory()->for($instructor, 'instructor')->for($index === 11 ? $design : $programming)
            ->create(['price' => 10000 * $index]);
        $revision = CourseRevision::factory()->for($course)->create();
        $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->saveOrFail();
        $settle($course, $buyer);
        $courses[$index] = $course;
    }
    $settle($courses[6], User::factory()->create());
    foreach ([1, 2] as $rating) {
        $enrollment = Enrollment::query()->forceCreate([
            'user_id' => User::factory()->create()->id, 'course_id' => $courses[6]->id, 'enrolled_at' => now(),
        ]);
        Review::query()->forceCreate(['enrollment_id' => $enrollment->id, 'rating' => $rating, 'comment' => 'Cần bổ sung ví dụ.']);
    }
    $courses[6]->category()->associate($design)->saveOrFail();
    $courses[6]->delete();

    $filters = ['startDate' => '2019-03-12', 'endDate' => '2019-03-12'];
    Livewire::actingAs($admin)->withoutLazyLoading()->test(TopRevenueCoursesWidget::class, ['pageFilters' => $filters])
        ->assertCountTableRecords(10)
        ->assertCanSeeTableRecords([$courses[6], $courses[11], $courses[10]], inOrder: true)
        ->assertCanNotSeeTableRecords([$courses[1]])
        ->assertTableColumnStateSet('payment_total', '120000.00', $courses[6])
        ->assertTableColumnStateSet('payment_count', 2, $courses[6])
        ->assertSeeText('1,50 ★ · 2 lượt')
        ->filterTable('low_rating')->assertCountTableRecords(1)->assertCanSeeTableRecords([$courses[6]]);
    Livewire::test(CategoryRevenueWidget::class, ['pageFilters' => $filters])
        ->assertCanSeeTableRecords([$programming, $design], inOrder: true)
        ->assertTableColumnStateSet('payment_total', '610000.00', $programming)
        ->assertTableColumnStateSet('payment_count', 11, $programming)
        ->assertTableColumnStateSet('payment_total', '110000.00', $design);

    $summary = app(RevenueReportMetrics::class)->summary(...RevenueReportDateRange::fromFilters($filters));
    expect($summary)->toMatchArray(['buyer_count' => 2, 'course_count' => 11, 'instructor_count' => 1, 'average_payment' => 60000.0]);
});

test('a period without sales shows empty rankings and zero sales metrics', function (): void {
    $filters = ['startDate' => '2010-01-01', 'endDate' => '2010-01-01'];
    $this->actingAs(User::factory()->admin()->create());

    foreach ([TopRevenueCoursesWidget::class, CategoryRevenueWidget::class] as $widget) {
        Livewire::withoutLazyLoading()->test($widget, ['pageFilters' => $filters])
            ->assertSee('Chưa có giao dịch đã xác minh trong kỳ');
    }

    $summary = app(RevenueReportMetrics::class)->summary(...RevenueReportDateRange::fromFilters($filters));
    expect($summary)->toMatchArray(['buyer_count' => 0, 'course_count' => 0, 'instructor_count' => 0, 'average_payment' => 0.0]);
});
