<?php

use App\Filament\Instructor\Pages\InstructorCashFlowHistory;
use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\CashFlowHistory;
use App\Filament\Pages\CourseStats;
use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\InstructorQuality;
use App\Filament\Pages\RevenueStats;
use App\Filament\Pages\ReviewStats;
use App\Filament\Pages\SystemStats;
use App\Filament\Pages\UserStats;
use App\Filament\Support\EnrollmentReportDateRange;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\UserReportDateRange;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('every report and history page shows the same shortcuts and resets the selected dates', function (string $page): void {
    $this->travelTo(now()->parse('2030-01-03 12:00:00'));
    $user = $page === InstructorCashFlowHistory::class
        ? User::factory()->instructor()->create()
        : User::factory()->admin()->create();

    Livewire::actingAs($user)
        ->test($page)
        ->assertSeeTextInOrder([
            'Khoảng thời gian', 'Toàn thời gian', 'Hôm nay', '7 ngày', '30 ngày',
            '3 tháng', 'Quý này', '12 tháng', 'Năm nay', 'Từ ngày', 'Đến ngày',
        ])
        ->assertDontSeeText('Khoảng nhanh')
        ->callAction(TestAction::make('lastSevenDays')->schemaComponent('quickPeriods', schema: 'filtersForm'))
        ->assertSet('filters.startDate', '2029-12-28')
        ->assertSet('filters.endDate', '2030-01-03')
        ->call('clearFilters')
        ->assertSet('filters.startDate', null)
        ->assertSet('filters.endDate', null);
})->with([
    'dashboard' => AdminDashboard::class,
    'system' => SystemStats::class,
    'revenue' => RevenueStats::class,
    'users' => UserStats::class,
    'courses' => CourseStats::class,
    'enrollments' => EnrollmentManagement::class,
    'reviews' => ReviewStats::class,
    'instructor quality' => InstructorQuality::class,
    'admin cash flow' => CashFlowHistory::class,
    'instructor cash flow' => InstructorCashFlowHistory::class,
]);

test('all time includes older records in reports that open on the last thirty days', function (string $page, string $range, string $firstDate): void {
    $this->travelTo(now()->parse('2030-01-03 12:00:00'));
    modelFixture('RevenueAllocation');
    modelFixture('Enrollment')['root']->forceFill(['enrolled_at' => '2027-03-06 09:00:00'])->saveOrFail();
    User::factory()->create(['created_at' => '2025-05-12 13:00:00']);

    $report = Livewire::actingAs(User::factory()->admin()->create())
        ->test($page)
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->callAction(TestAction::make('allTime')->schemaComponent('quickPeriods', schema: 'filtersForm'))
        ->assertDontSee('Áp dụng bộ lọc 30 ngày gần nhất.');

    [$start, $end] = $range::fromFilters($report->get('filters'));
    expect($start->toDateString())->toBe($firstDate)
        ->and($end->toDateString())->toBe('2030-01-03');

    $report->set('filters.startDate', '2030-01-02')
        ->assertSet('filters.period', null)
        ->call('clearFilters')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.');
})->with([
    'revenue' => [RevenueStats::class, RevenueReportDateRange::class, '2026-11-18'],
    'users' => [UserStats::class, UserReportDateRange::class, '2025-05-12'],
    'enrollments' => [EnrollmentManagement::class, EnrollmentReportDateRange::class, '2027-03-06'],
]);
