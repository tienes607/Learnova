<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\CourseSubmission;
use Illuminate\Database\Query\JoinClause;

class CourseReportMetrics
{
    /**
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function statusDistribution(): array
    {
        $pendingSubmissions = CourseSubmission::query()
            ->select('course_id')
            ->where('status', 'pending')
            ->groupBy('course_id');

        $counts = Course::query()
            ->leftJoinSub($pendingSubmissions, 'pending_submissions', function (JoinClause $join): void {
                $join->on('courses.id', '=', 'pending_submissions.course_id');
            })
            ->whereNull('courses.deleted_at')
            ->selectRaw("CASE WHEN pending_submissions.course_id IS NOT NULL THEN 'pending' ELSE courses.status END AS report_status, COUNT(courses.id) AS total")
            ->groupBy('report_status')
            ->pluck('total', 'report_status');

        $statuses = [
            'draft' => 'Nháp',
            'pending' => 'Chờ duyệt',
            'published' => 'Đã xuất bản',
            'unpublished' => 'Đã gỡ',
        ];

        return [
            'labels' => array_values($statuses),
            'counts' => array_map(
                static fn (string $status): int => (int) ($counts[$status] ?? 0),
                array_keys($statuses),
            ),
        ];
    }

    /**
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function categoryDistribution(): array
    {
        $rows = Course::query()
            ->join('categories', 'courses.category_id', '=', 'categories.id')
            ->whereNull('courses.deleted_at')
            ->selectRaw('categories.name AS category_name, COUNT(courses.id) AS total')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total')
            ->orderBy('categories.name')
            ->get();

        return [
            'labels' => $rows->pluck('category_name')->all(),
            'counts' => $rows->pluck('total')->map(static fn (mixed $total): int => (int) $total)->all(),
        ];
    }
}
