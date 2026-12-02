<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UserReportDateRange;
use App\Models\User;
use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class UserStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Chỉ số người dùng';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        [$start, $end] = UserReportDateRange::fromFilters($this->pageFilters);
        [$previousStart, $previousEnd] = UserReportDateRange::previousPeriod($start, $end);

        $totals = $this->getTotals($start, $end);
        $previousTotals = $this->getTotals($previousStart, $previousEnd);
        $days = UserReportDateRange::days($start, $end);
        $previousDays = UserReportDateRange::days($previousStart, $previousEnd);
        $averagePerDay = $totals['users_count'] / $days;
        $previousAveragePerDay = $previousTotals['users_count'] / $previousDays;
        $userChange = $this->getComparison($totals['users_count'], $previousTotals['users_count'], 'người dùng');
        $studentChange = $this->getComparison($totals['students_count'], $previousTotals['students_count'], 'học viên');
        $instructorChange = $this->getComparison($totals['instructors_count'], $previousTotals['instructors_count'], 'giảng viên');
        $averageChange = $this->getComparison($averagePerDay, $previousAveragePerDay, 'người/ngày');

        return [
            Stat::make('Người dùng mới', number_format($totals['users_count'], 0, ',', '.'))
                ->description($userChange['description'])
                ->descriptionIcon($userChange['icon'])
                ->color($userChange['color']),
            Stat::make('Học viên mới', number_format($totals['students_count'], 0, ',', '.'))
                ->description($studentChange['description'])
                ->descriptionIcon($studentChange['icon'])
                ->color($studentChange['color']),
            Stat::make('Giảng viên mới', number_format($totals['instructors_count'], 0, ',', '.'))
                ->description($instructorChange['description'])
                ->descriptionIcon($instructorChange['icon'])
                ->color($instructorChange['color']),
            Stat::make('Đăng ký trung bình mỗi ngày', number_format($averagePerDay, 1, ',', '.'))
                ->description($averageChange['description'])
                ->descriptionIcon($averageChange['icon'])
                ->color($averageChange['color']),
            Stat::make('Học viên mới đang hoạt động', number_format($totals['active_students_count'], 0, ',', '.')),
        ];
    }

    /**
     * @return array{users_count: int, students_count: int, instructors_count: int, active_students_count: int}
     */
    private function getTotals(Carbon $start, Carbon $end): array
    {
        $totals = User::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('role', ['student', 'instructor'])
            ->selectRaw('COUNT(*) as users_count')
            ->selectRaw("SUM(CASE WHEN role = 'student' THEN 1 ELSE 0 END) as students_count")
            ->selectRaw("SUM(CASE WHEN role = 'instructor' THEN 1 ELSE 0 END) as instructors_count")
            ->selectRaw("SUM(CASE WHEN role = 'student' AND status = 'active' THEN 1 ELSE 0 END) as active_students_count")
            ->firstOrFail();

        return [
            'users_count' => (int) $totals->users_count,
            'students_count' => (int) $totals->students_count,
            'instructors_count' => (int) $totals->instructors_count,
            'active_students_count' => (int) $totals->active_students_count,
        ];
    }

    /**
     * @return array{description: string, icon: string, color: string}
     */
    private function getComparison(int|float $current, int|float $previous, string $unit): array
    {
        $difference = $current - $previous;

        if ($difference === 0.0 || $difference === 0) {
            return [
                'description' => 'Không đổi so với kỳ trước',
                'icon' => 'heroicon-m-minus',
                'color' => 'gray',
            ];
        }

        $isIncrease = $difference > 0;

        if ($previous === 0 || $previous === 0.0) {
            $amount = number_format(abs($difference), 1, ',', '.');
            $amount = rtrim(rtrim($amount, '0'), ',');

            return [
                'description' => ($isIncrease ? '+' : '−').$amount.' '.$unit.' so với kỳ trước',
                'icon' => $isIncrease ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down',
                'color' => $isIncrease ? 'success' : 'danger',
            ];
        }

        $percentage = abs(($difference / $previous) * 100);
        $percentage = rtrim(rtrim(number_format($percentage, 1, ',', '.'), '0'), ',');

        return [
            'description' => ($isIncrease ? 'Tăng ' : 'Giảm ').$percentage.'% so với kỳ trước',
            'icon' => $isIncrease ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down',
            'color' => $isIncrease ? 'success' : 'danger',
        ];
    }
}
