<?php

namespace App\Filament\Widgets;

use App\Filament\Support\EnrollmentReportDateRange;
use App\Models\Enrollment;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * FR-71 — Thống kê Khóa học / Phân bố chuyên ngành đào tạo
 *
 * FR-71 BR01: Mỗi khóa học chỉ thuộc một danh mục chính để thống kê.
 */
class CategoryDistributionWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Phân bổ Tỷ trọng Chuyên ngành Đào tạo';

    protected ?string $description = 'Cơ cấu ghi danh theo danh mục khóa học';

    protected ?string $maxHeight = '300px';

    protected ?string $emptyStateHeading = 'Chưa có dữ liệu ghi danh';

    protected ?string $emptyStateDescription = 'Chưa có lượt ghi danh nào cho các khóa học đã xuất bản.';

    protected string $color = 'info';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected bool $alwaysFilterByDate = false;

    protected function getData(): array
    {
        [$start, $end] = EnrollmentReportDateRange::fromFilters($this->pageFilters);
        $categoryId = $this->pageFilters['categoryId'] ?? null;
        $hasDateFilter = filled($this->pageFilters['startDate'] ?? null)
            || filled($this->pageFilters['endDate'] ?? null)
            || filled($this->pageFilters['period'] ?? null);

        // FR-71: Thống kê lượt ghi danh theo danh mục chính của khóa học đã xuất bản
        $rows = Enrollment::query()
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->join('categories', 'courses.category_id', '=', 'categories.id')
            ->whereNull('courses.deleted_at')
            ->where('courses.status', 'published')
            ->when($this->alwaysFilterByDate || $hasDateFilter, fn ($query) => $query->whereBetween('enrollments.enrolled_at', [$start, $end]))
            ->when(filled($categoryId), fn ($query) => $query->where('categories.id', $categoryId))
            ->selectRaw('categories.id as category_id, categories.name as category_name, COUNT(enrollments.id) as total_enrollments')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total_enrollments')
            ->get();

        if ($rows->isEmpty()) {
            // FR-71 MS01: Trả về mảng rỗng để Filament hiển thị empty state thay vì canvas trắng
            return [];
        }

        $colors = [
            'rgba(59, 130, 246, 0.8)',   // blue
            'rgba(168, 85, 247, 0.8)',   // purple
            'rgba(34, 197, 94, 0.8)',    // green
            'rgba(249, 115, 22, 0.8)',   // orange
            'rgba(239, 68, 68, 0.8)',    // red
            'rgba(234, 179, 8, 0.8)',    // yellow
            'rgba(20, 184, 166, 0.8)',   // teal
            'rgba(236, 72, 153, 0.8)',   // pink
        ];

        $labels = [];
        $data = [];
        $bgColors = [];

        foreach ($rows as $index => $row) {
            $labels[] = $row->category_name;
            $data[] = (int) $row->total_enrollments;
            $bgColors[] = $colors[$index % count($colors)];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Lượt ghi danh',
                    'data' => $data,
                    'backgroundColor' => $bgColors,
                    'borderWidth' => 1,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
