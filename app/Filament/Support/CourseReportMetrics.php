<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\CourseSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class CourseReportMetrics
{
    public const STATUS_COLORS = ['#64748b', '#eab308', '#22c55e', '#f97316'];

    private const STATUS_LABELS = [
        'draft' => 'Nháp',
        'pending' => 'Chờ duyệt',
        'published' => 'Đã xuất bản',
        'unpublished' => 'Đã gỡ',
    ];

    /**
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function statusDistribution(?array $filters = null): array
    {
        $counts = DB::query()->fromSub($this->classifiedCourses($filters), 'classified')
            ->selectRaw('report_status, COUNT(*) AS total')
            ->groupBy('report_status')
            ->pluck('total', 'report_status');

        return [
            'labels' => array_values(self::STATUS_LABELS),
            'counts' => array_map(
                static fn (string $status): int => (int) ($counts[$status] ?? 0),
                array_keys(self::STATUS_LABELS),
            ),
        ];
    }

    /** @return EloquentBuilder<Course> */
    private function courses(?array $filters, ?ReportDateRange $period = null): EloquentBuilder
    {
        $categoryId = $filters['categoryId'] ?? null;
        $courses = Course::query();

        if (filled($categoryId)) {
            $courses->where('courses.category_id', filter_var($categoryId, FILTER_VALIDATE_INT) ?: 0);
        }

        return ($period ?? ReportDateRange::fromFilters($filters))->apply($courses, 'courses.created_at');
    }

    public function categoryCount(?array $filters): int
    {
        return $this->courses($filters)->distinct()->count('category_id');
    }

    /** @return array{labels: list<string>, counts: list<int>} */
    public function monthlyCreations(?array $filters): array
    {
        $period = ReportDateRange::fromFilters($filters);
        $end = $period->end?->toImmutable() ?? now()->toImmutable();
        $allTime = ReportDateRange::isAllTime($filters);
        $firstMonth = $period->start?->toImmutable()->startOfMonth() ?? $end->startOfMonth()->subMonths(11);
        $counts = $this->courses($filters, $period)
            ->when(! $allTime && $period->start === null, fn (EloquentBuilder $query): EloquentBuilder => $query->where('created_at', '>=', $firstMonth))
            ->when($period->end === null, fn (EloquentBuilder $query): EloquentBuilder => $query->where('created_at', '<=', $end->format('Y-m-d H:i:s.u')))
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') AS month_key, COUNT(*) AS total")
            ->groupBy('month_key')
            ->orderBy('month_key')
            ->pluck('total', 'month_key');

        if ($allTime && $counts->isNotEmpty()) {
            $firstMonth = CarbonImmutable::parse($counts->keys()->first().'-01');
        }

        $labels = [];
        $values = [];
        for ($month = $firstMonth; $month <= $end; $month = $month->addMonth()) {
            $labels[] = $month->format('m/Y');
            $values[] = (int) ($counts[$month->format('Y-m')] ?? 0);
        }

        return ['labels' => $labels, 'counts' => $values];
    }

    private function classifiedCourses(?array $filters): Builder
    {
        $pendingSubmissions = CourseSubmission::query()
            ->select('course_id')
            ->where('status', 'pending')
            ->groupBy('course_id');

        return $this->courses($filters)
            ->leftJoinSub($pendingSubmissions, 'pending_submissions', function (JoinClause $join): void {
                $join->on('courses.id', '=', 'pending_submissions.course_id');
            })
            ->select('courses.category_id')
            ->selectRaw("CASE WHEN pending_submissions.course_id IS NOT NULL THEN 'pending' ELSE courses.status END AS report_status")
            ->toBase();
    }

    /**
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function categoryDistribution(): array
    {
        $rows = $this->categoryStatusBreakdown();

        return [
            'labels' => array_column($rows, 'label'),
            'counts' => array_column($rows, 'count'),
        ];
    }

    /**
     * @return list<array{id: int, label: string, count: int, statuses: array<string, int>}>
     */
    public function categoryStatusBreakdown(?array $filters = null, ?int $limit = null): array
    {
        $query = DB::query()->fromSub($this->classifiedCourses($filters), 'classified')
            ->join('categories', 'classified.category_id', '=', 'categories.id')
            ->select('categories.id', 'categories.name')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total')
            ->orderBy('categories.name')
            ->orderBy('categories.id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        foreach (array_keys(self::STATUS_LABELS) as $status) {
            $query->selectRaw("SUM(CASE WHEN report_status = ? THEN 1 ELSE 0 END) AS {$status}_count", [$status]);
        }

        return $query->get()->map(static function (object $row): array {
            $statuses = [];
            foreach (self::STATUS_LABELS as $status => $label) {
                $statuses[$label] = (int) $row->{$status.'_count'};
            }

            return ['id' => (int) $row->id, 'label' => $row->name, 'count' => (int) $row->total, 'statuses' => $statuses];
        })->all();
    }
}
