<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Models\Enrollment;
use Filament\Widgets\ChartWidget;

/**
 * FR-71 — Thống kê Khóa học / Phân bố chuyên ngành đào tạo
 *
 * FR-71 BR01: Mỗi khóa học chỉ thuộc một danh mục chính để thống kê.
 */
class CategoryDistributionWidget extends ChartWidget
{
    protected ?string $heading = 'Phân bổ Tỷ trọng Chuyên ngành Đào tạo';

    protected ?string $subheading = 'Cơ cấu ghi danh theo danh mục khóa học';

    protected string $color = 'info';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        // FR-71: Phân nhóm theo danh mục chính (parent = null), tính số enrollment
        $categories = Category::query()
            ->whereNull('parent_id')
            ->with([
                'courses' => fn ($q) => $q->whereNull('deleted_at')->where('status', 'published'),
            ])
            ->get();

        if ($categories->isEmpty()) {
            // FR-71 MS01: Dữ liệu khóa học trống
            return [
                'datasets' => [['label' => 'Chưa có dữ liệu', 'data' => [], 'backgroundColor' => []]],
                'labels' => [],
            ];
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
        $i = 0;

        foreach ($categories as $category) {
            $courseIds = $category->courses->pluck('id');
            if ($courseIds->isEmpty()) {
                continue;
            }

            $enrollmentCount = Enrollment::query()
                ->whereIn('course_id', $courseIds)
                ->count();

            if ($enrollmentCount === 0) {
                continue;
            }

            $labels[] = $category->name;
            $data[] = $enrollmentCount;
            $bgColors[] = $colors[$i % count($colors)];
            $i++;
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
