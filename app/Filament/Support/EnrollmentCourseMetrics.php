<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentCourseMetrics
{
    /**
     * @param  array<string, mixed>|null  $filters
     * @return Builder<Course>
     */
    public static function query(?array $filters): Builder
    {
        [$start, $end] = EnrollmentReportDateRange::fromFilters($filters);
        $categoryId = $filters['categoryId'] ?? null;

        $totals = Enrollment::query()
            ->whereBetween('enrolled_at', [$start, $end])
            ->selectRaw('course_id, COUNT(*) as enrollments_count')
            ->groupBy('course_id');

        return Course::query()
            ->joinSub($totals, 'enrollment_totals', 'courses.id', '=', 'enrollment_totals.course_id')
            ->when(filled($categoryId), fn (Builder $query): Builder => $query->where('courses.category_id', $categoryId))
            ->select('courses.id', 'courses.title', 'courses.instructor_id', 'enrollment_totals.enrollments_count');
    }
}
