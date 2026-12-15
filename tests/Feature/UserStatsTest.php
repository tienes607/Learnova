<?php

use App\Filament\Pages\UserStats;
use App\Filament\Widgets\UserGrowthReportChartWidget;
use App\Filament\Widgets\UserRoleDistributionWidget;
use App\Filament\Widgets\UserStatsOverview;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

use function Pest\Laravel\travelTo;

uses(DatabaseTransactions::class);

test('admins can view the user report with its filters and widgets', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/reports/users')
        ->assertOk()
        ->assertSee('Thống kê người dùng')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->assertSee('Khoảng thời gian')
        ->assertSee('7 ngày');
});

test('students cannot view the user report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/reports/users')
        ->assertForbidden();
});

test('user report counts registrations by role and compares the previous period', function (): void {
    travelTo('2040-11-30 12:00:00');

    User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-11-20 08:00:00.000000',
        'updated_at' => '2040-11-20 08:00:00.000000',
    ]);
    User::factory()->instructor()->create([
        'created_at' => '2040-11-21 08:00:00.000000',
        'updated_at' => '2040-11-21 08:00:00.000000',
    ]);
    User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-11-18 08:00:00.000000',
        'updated_at' => '2040-11-18 08:00:00.000000',
    ]);
    User::factory()->admin()->create([
        'created_at' => '2040-11-21 08:00:00.000000',
        'updated_at' => '2040-11-21 08:00:00.000000',
    ]);
    User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-11-22 08:00:00.000000',
        'updated_at' => '2040-11-22 08:00:00.000000',
    ]);
    $deletedStudent = User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-11-21 08:00:00.000000',
        'updated_at' => '2040-11-21 08:00:00.000000',
    ]);
    $deletedStudent->delete();

    $widget = new class extends UserStatsOverview
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2040-11-20',
        'endDate' => '2040-11-21',
    ];

    $stats = $widget->exposedStats();
    expect($stats[4]->getValue())->toBe('1');
    expect($stats[6]->getLabel())->toBe('Tổng học viên đang hoạt động')
        ->and($stats[6]->getValue())->toBe('3');
    User::where('role', 'student')->whereDate('created_at', '2040-11-20')->update(['status' => 'locked']);
    $updatedStats = $widget->exposedStats();
    expect($updatedStats[4]->getValue())->toBe('0')
        ->and($updatedStats[6]->getValue())->toBe('2')
        ->and($updatedStats[1]->getValue())->toBe('1');

    expect($stats[0]->getValue())->toBe('2')
        ->and($stats[0]->getDescription())->toBe('Tăng 100% so với kỳ trước');
    expect($stats[1]->getValue())->toBe('1')
        ->and($stats[1]->getDescription())->toBe('Không đổi so với kỳ trước');
    expect($stats[2]->getValue())->toBe('1')
        ->and($stats[2]->getDescription())->toBe('+1 giảng viên so với kỳ trước');
    expect($stats[3]->getValue())->toBe('1,0')
        ->and($stats[3]->getDescription())->toBe('Tăng 100% so với kỳ trước');
});

test('user report applies the seven day preset to its summary metrics', function (): void {
    travelTo('2040-11-30 12:00:00');

    User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-11-29 08:00:00.000000',
        'updated_at' => '2040-11-29 08:00:00.000000',
    ]);
    User::factory()->instructor()->create([
        'created_at' => '2040-11-22 08:00:00.000000',
        'updated_at' => '2040-11-22 08:00:00.000000',
    ]);

    $widget = new class extends UserStatsOverview
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };
    $widget->pageFilters = ['period' => '7_days'];

    $stats = $widget->exposedStats();

    expect($stats[0]->getValue())->toBe('1');
});

test('user growth chart groups daily registrations by role', function (): void {
    travelTo('2040-11-30 12:00:00');

    User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-11-21 08:00:00.000000',
        'updated_at' => '2040-11-21 08:00:00.000000',
    ]);
    User::factory()->instructor()->create([
        'created_at' => '2040-11-21 09:00:00.000000',
        'updated_at' => '2040-11-21 09:00:00.000000',
    ]);
    User::factory()->admin()->create([
        'created_at' => '2040-11-21 10:00:00.000000',
        'updated_at' => '2040-11-21 10:00:00.000000',
    ]);

    $widget = new class extends UserGrowthReportChartWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2040-11-20',
        'endDate' => '2040-11-21',
    ];

    $data = $widget->exposedData();

    expect($data['labels'])->toBe(['20/11', '21/11']);
    expect($data['datasets'][0]['data'])->toBe([0, 1]);
    expect($data['datasets'][1]['data'])->toBe([0, 1]);
});

test('user growth chart groups longer periods by week and fills missing weeks', function (): void {
    travelTo('2040-11-30 12:00:00');

    User::factory()->create([
        'role' => 'student',
        'status' => 'locked',
        'created_at' => '2040-10-01 08:00:00.000000',
        'updated_at' => '2040-10-01 08:00:00.000000',
    ]);
    User::factory()->instructor()->create([
        'created_at' => '2040-11-29 08:00:00.000000',
        'updated_at' => '2040-11-29 08:00:00.000000',
    ]);

    $widget = new class extends UserGrowthReportChartWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2040-10-01',
        'endDate' => '2040-11-29',
    ];

    $data = $widget->exposedData();

    expect($data['labels'])->toBe([
        '01/10', '08/10', '15/10', '22/10', '29/10', '05/11', '12/11', '19/11', '26/11',
    ]);
    expect($data['datasets'][0]['data'])->toBe([1, 0, 0, 0, 0, 0, 0, 0, 0]);
    expect($data['datasets'][1]['data'])->toBe([0, 0, 0, 0, 0, 0, 0, 0, 1]);
    expect($data['datasets'][2]['data'])->toBe(array_fill(0, 9, 0));
});

test('user growth chart groups year long periods by month', function (): void {
    travelTo('2041-01-01 12:00:00');

    User::factory()->create([
        'role' => 'student',
        'created_at' => '2040-05-15 08:00:00.000000',
        'updated_at' => '2040-05-15 08:00:00.000000',
    ]);
    User::factory()->instructor()->create([
        'created_at' => '2040-12-30 08:00:00.000000',
        'updated_at' => '2040-12-30 08:00:00.000000',
    ]);

    $widget = new class extends UserGrowthReportChartWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2040-01-01',
        'endDate' => '2040-12-31',
    ];

    $data = $widget->exposedData();

    expect($data['labels'])->toBe([
        '01/2040', '02/2040', '03/2040', '04/2040', '05/2040', '06/2040',
        '07/2040', '08/2040', '09/2040', '10/2040', '11/2040', '12/2040',
    ]);
    expect($data['datasets'][0]['data'])->toBe([0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0]);
    expect($data['datasets'][1]['data'])->toBe([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1]);
});

test('user report displays its summary, growth and role distribution widgets', function (): void {
    $page = new UserStats;

    expect($page->getWidgets())->toBe([
        UserStatsOverview::class,
        UserGrowthReportChartWidget::class,
        UserRoleDistributionWidget::class,
    ]);
});

test('user report shows cumulative users through the end date and role shares for new registrations', function (): void {
    $admin = User::factory()->admin()->create(['created_at' => '2001-01-15']);
    User::factory()->create(['created_at' => '2000-12-31']);
    User::factory()->create(['created_at' => '2001-01-01']);
    User::factory()->locked()->create(['created_at' => '2001-01-15']);
    User::factory()->instructor()->create(['created_at' => '2001-01-31 23:59:59.999999']);
    User::factory()->create(['created_at' => '2001-02-01']);
    User::factory()->create(['created_at' => '2001-01-20'])->delete();

    $filters = ['pageFilters' => ['startDate' => '2001-01-01', 'endDate' => '2001-01-31']];

    Livewire::actingAs($admin)->withoutLazyLoading()->test(UserStatsOverview::class, $filters)
        ->assertSeeInOrder(['Tổng người dùng', '4', 'Lũy kế đến ngày 31/01/2001']);

    Livewire::test(UserRoleDistributionWidget::class, $filters)
        ->assertSee('2 học viên (66,7%) · 1 giảng viên (33,3%)');
});

test('user role distribution shows an empty state for a period without registrations', function (): void {
    $admin = User::factory()->admin()->create(['created_at' => '2040-01-15']);

    Livewire::actingAs($admin)->withoutLazyLoading()->test(UserRoleDistributionWidget::class, [
        'pageFilters' => ['startDate' => '2040-01-01', 'endDate' => '2040-01-31'],
    ])->assertSee('Chưa có người dùng mới trong kỳ');
});

test('admins can regroup registrations across the new year without changing the date range', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['created_at' => '2040-12-30 10:00:00']);
    User::factory()->instructor()->create(['created_at' => '2041-01-01 10:00:00']);
    User::factory()->create(['created_at' => '2040-12-29 10:00:00']);

    $chart = Livewire::actingAs($admin)->withoutLazyLoading()->test(UserGrowthReportChartWidget::class, [
        'pageFilters' => ['startDate' => '2040-12-30', 'endDate' => '2041-01-01'],
    ])->assertSee('Theo tuần');

    foreach ([
        'week' => [['24/12', '31/12'], [1, 0], [0, 1]],
        'month' => [['12/2040', '01/2041'], [1, 0], [0, 1]],
        'day' => [['30/12', '31/12', '01/01'], [1, 0, 0], [0, 0, 1]],
    ] as $filter => [$labels, $students, $instructors]) {
        $chart->set('filter', $filter)
            ->assertDispatched('updateChartData', static fn (string $event, array $params): bool => $params['data']['labels'] === $labels
                && $params['data']['datasets'][0]['data'] === $students
                && $params['data']['datasets'][1]['data'] === $instructors);
    }
});
