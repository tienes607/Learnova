<?php

namespace App\Filament\Widgets;

use App\Filament\Support\EnrollmentReportDateRange;
use App\Models\Enrollment;
use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EnrollmentStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|array|null $columns = ['@sm' => 2, '@3xl' => 4];

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        [$start, $end] = EnrollmentReportDateRange::fromFilters($this->pageFilters);
        [$previousStart, $previousEnd] = EnrollmentReportDateRange::previousPeriod($start, $end);

        $totals = $this->getTotals($start, $end);
        $previousTotals = $this->getTotals($previousStart, $previousEnd);
        $days = EnrollmentReportDateRange::days($start, $end);
        $previousDays = EnrollmentReportDateRange::days($previousStart, $previousEnd);
        $dailyAverage = $totals['enrollments_count'] / $days;
        $previousDailyAverage = $previousTotals['enrollments_count'] / $previousDays;
        $enrollmentChange = $this->getComparison($totals['enrollments_count'], $previousTotals['enrollments_count'], 'lượt');
        $learnerChange = $this->getComparison($totals['learners_count'], $previousTotals['learners_count'], 'học viên');
        $courseChange = $this->getComparison($totals['courses_count'], $previousTotals['courses_count'], 'khóa học');
        $dailyAverageChange = $this->getComparison($dailyAverage, $previousDailyAverage, 'lượt/ngày');

        return [
            Stat::make('Tổng số lượt ghi danh', number_format($totals['enrollments_count'], 0, ',', '.'))
                ->description($enrollmentChange['description'])
                ->descriptionIcon($enrollmentChange['icon'])
                ->color($enrollmentChange['color']),
            Stat::make('Học viên tham gia', number_format($totals['learners_count'], 0, ',', '.'))
                ->description($learnerChange['description'])
                ->descriptionIcon($learnerChange['icon'])
                ->color($learnerChange['color']),
            Stat::make('Khóa học có ghi danh', number_format($totals['courses_count'], 0, ',', '.'))
                ->description($courseChange['description'])
                ->descriptionIcon($courseChange['icon'])
                ->color($courseChange['color']),
            Stat::make('Trung bình mỗi ngày', number_format($dailyAverage, 1, ',', '.'))
                ->description($dailyAverageChange['description'])
                ->descriptionIcon($dailyAverageChange['icon'])
                ->color($dailyAverageChange['color']),
        ];
    }

    /**
     * @return array{enrollments_count: int, learners_count: int, courses_count: int}
     */
    private function getTotals(Carbon $start, Carbon $end): array
    {
        $totals = Enrollment::query()
            ->whereBetween('enrolled_at', [$start, $end])
            ->when(filled($this->pageFilters['categoryId'] ?? null), fn ($query) => $query->whereHas(
                'course',
                fn ($courseQuery) => $courseQuery->where('category_id', $this->pageFilters['categoryId']),
            ))
            ->selectRaw('COUNT(*) as enrollments_count')
            ->selectRaw('COUNT(DISTINCT user_id) as learners_count')
            ->selectRaw('COUNT(DISTINCT course_id) as courses_count')
            ->firstOrFail();

        return [
            'enrollments_count' => (int) $totals->enrollments_count,
            'learners_count' => (int) $totals->learners_count,
            'courses_count' => (int) $totals->courses_count,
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
