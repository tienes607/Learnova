<?php

namespace App\Filament\Widgets;

use App\Filament\Support\HandlesStatsLoadFailures;
use App\Models\Course;
use App\Models\CourseSubmission;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CourseManagementOverview extends StatsOverviewWidget
{
    use HandlesStatsLoadFailures;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = 3;

    protected function getStats(): array
    {
        $activeCourses = Course::query()->whereNull('deleted_at');
        $totalCourses = (clone $activeCourses)->count();
        $publishedCourses = (clone $activeCourses)->where('status', 'published')->count();
        $pendingCourses = (clone $activeCourses)
            ->whereHas('submissions', fn ($query) => $query->where('status', 'pending'))
            ->count();

        return [
            Stat::make('Tổng khóa học', number_format($totalCourses))
                ->chart($this->getMonthlyCourseChart())
                ->color('info'),
            Stat::make('Đã xuất bản', number_format($publishedCourses))
                ->chart($this->getMonthlyPublishedCourseChart())
                ->color('success'),
            Stat::make('Chờ duyệt', number_format($pendingCourses))
                ->chart($this->getMonthlyPendingSubmissionChart())
                ->color('warning'),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function getMonthlyCourseChart(): array
    {
        return $this->getMonthlyCounts(
            Course::query()->whereNull('deleted_at'),
            'created_at',
        );
    }

    /**
     * @return array<int, int>
     */
    private function getMonthlyPublishedCourseChart(): array
    {
        return $this->getMonthlyCounts(
            Course::query()->whereNull('deleted_at')->where('status', 'published'),
            'published_at',
        );
    }

    /**
     * @return array<int, int>
     */
    private function getMonthlyPendingSubmissionChart(): array
    {
        $months = $this->getChartMonths();
        $start = $months->first()->copy()->startOfMonth();
        $end = $months->last()->copy()->endOfMonth();

        $counts = CourseSubmission::query()
            ->where('status', 'pending')
            ->whereBetween('submitted_at', [$start, $end])
            ->whereHas('course', fn ($query) => $query->whereNull('deleted_at'))
            ->selectRaw('YEAR(submitted_at) as year, MONTH(submitted_at) as month, COUNT(*) as total')
            ->groupByRaw('YEAR(submitted_at), MONTH(submitted_at)')
            ->get()
            ->keyBy(fn (CourseSubmission $submission): string => sprintf('%04d-%02d', $submission->year, $submission->month));

        return $months->map(fn (Carbon $month): int => (int) ($counts->get($month->format('Y-m'))?->total ?? 0))
            ->all();
    }

    /**
     * @param  Builder<Course>  $query
     * @return array<int, int>
     */
    private function getMonthlyCounts(Builder $query, string $dateColumn): array
    {
        $months = $this->getChartMonths();
        $start = $months->first()->copy()->startOfMonth();
        $end = $months->last()->copy()->endOfMonth();

        $counts = $query
            ->whereBetween($dateColumn, [$start, $end])
            ->selectRaw("YEAR($dateColumn) as year, MONTH($dateColumn) as month, COUNT(*) as total")
            ->groupByRaw("YEAR($dateColumn), MONTH($dateColumn)")
            ->get()
            ->keyBy(fn (Course $course): string => sprintf('%04d-%02d', $course->year, $course->month));

        return $months->map(fn (Carbon $month): int => (int) ($counts->get($month->format('Y-m'))?->total ?? 0))
            ->all();
    }

    /**
     * @return Collection<int, Carbon>
     */
    private function getChartMonths(): Collection
    {
        return collect(range(11, 0))
            ->map(fn (int $offset): Carbon => now()->startOfMonth()->subMonths($offset));
    }
}
