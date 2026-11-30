<?php

use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\EnrollmentStatsOverview;
use App\Filament\Widgets\PopularCoursesChartWidget;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the enrollment report with the recent thirty day default', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get('/admin/enrollments')
        ->assertOk()
        ->assertSee('Thống kê lượt ghi danh')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->assertSee('Khoảng nhanh')
        ->assertSee('7 ngày')
        ->assertSee('Danh mục')
        ->assertSee('Tổng số lượt ghi danh');
});

test('students cannot view the enrollment report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/enrollments')
        ->assertForbidden();
});

test('enrollment report counts each enrollment once inside the selected dates', function (): void {
    $enrollmentInRange = modelFixture('Enrollment')['root'];
    $enrollmentOutOfRange = modelFixture('Enrollment')['root'];

    DB::table('enrollments')->where('id', $enrollmentInRange->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $enrollmentOutOfRange->id)->update([
        'enrolled_at' => '2026-11-19 08:00:00.000000',
    ]);

    $widget = new class extends EnrollmentStatsOverview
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
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $stats = $widget->exposedStats();

    expect($stats[0]->getValue())->toBe('1');
    expect($stats[1]->getValue())->toBe('1');
    expect($stats[2]->getValue())->toBe('1');
    expect($stats[3]->getValue())->toBe('0,5');
});

test('enrollment report compares totals with the immediately preceding period', function (): void {
    $currentEnrollment = modelFixture('Enrollment')['root'];
    $previousEnrollmentOne = modelFixture('Enrollment')['root'];
    $previousEnrollmentTwo = modelFixture('Enrollment')['root'];

    DB::table('enrollments')->where('id', $currentEnrollment->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $previousEnrollmentOne->id)->update([
        'enrolled_at' => '2026-11-18 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $previousEnrollmentTwo->id)->update([
        'enrolled_at' => '2026-11-19 08:00:00.000000',
    ]);

    $widget = new class extends EnrollmentStatsOverview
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
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $stats = $widget->exposedStats();

    expect($stats[0]->getDescription())->toBe('Giảm 50% so với kỳ trước');
});

test('enrollment report applies quick date presets to all summary metrics', function (): void {
    travelTo('2026-11-30 12:00:00');

    $enrollmentInRange = modelFixture('Enrollment')['root'];
    $enrollmentOutOfRange = modelFixture('Enrollment')['root'];
    DB::table('enrollments')->where('id', $enrollmentInRange->id)->update([
        'enrolled_at' => '2026-11-29 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $enrollmentOutOfRange->id)->update([
        'enrolled_at' => '2026-11-22 08:00:00.000000',
    ]);

    $widget = new class extends EnrollmentStatsOverview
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

test('enrollment report ranks courses inside the selected dates', function (): void {
    $enrollment = modelFixture('Enrollment')['root'];
    DB::table('enrollments')->where('id', $enrollment->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);

    $widget = new class extends PopularCoursesChartWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $data = $widget->exposedData();

    expect($data['labels'])->toBe(['PHP căn bản']);
    expect($data['datasets'][0]['data'])->toBe([1]);
});

test('enrollment report shows category distribution for the selected period and category', function (): void {
    $fixture = modelFixture('EnrollmentGrant');
    $enrollment = $fixture['models']['Enrollment'];
    DB::table('enrollments')->where('id', $enrollment->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);

    $widget = new class extends CategoryDistributionWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
        'categoryId' => (string) $fixture['models']['Category']->id,
    ];

    $data = $widget->exposedData();

    expect($data['labels'])->toContain('Lập trình');
    expect($data['datasets'][0]['data'])->toBe([1]);
});

test('enrollment report page displays its summary and chart widgets', function (): void {
    $page = new EnrollmentManagement;

    expect($page->getWidgets())
        ->toBe([
            EnrollmentStatsOverview::class,
            EnrollmentChartWidget::class,
            PopularCoursesChartWidget::class,
            CategoryDistributionWidget::class,
        ]);
});
