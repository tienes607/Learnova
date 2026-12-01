<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\CourseSubmission;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class CourseReportMetrics
{
    private const STATUS_LABELS = [
        'draft' => 'Nháp',
        'pending' => 'Chờ duyệt',
        'published' => 'Đã xuất bản',
        'unpublished' => 'Đã gỡ',
    ];

    /**
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function statusDistribution(): array
    {
        $counts = DB::query()->fromSub($this->classifiedCourses(), 'classified')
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

    private function classifiedCourses(): Builder
    {
        $pendingSubmissions = CourseSubmission::query()
            ->select('course_id')
            ->where('status', 'pending')
            ->groupBy('course_id');

        return Course::query()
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
    public function categoryStatusBreakdown(): array
    {
        $query = DB::query()->fromSub($this->classifiedCourses(), 'classified')
            ->join('categories', 'classified.category_id', '=', 'categories.id')
            ->select('categories.id', 'categories.name')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total')
            ->orderBy('categories.name')
            ->orderBy('categories.id');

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
