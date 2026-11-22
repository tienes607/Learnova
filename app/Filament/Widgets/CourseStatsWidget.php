<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use Filament\Widgets\ChartWidget;

class CourseStatsWidget extends ChartWidget
{
    protected ?string $heading = 'Thống kê Khóa học theo Trạng thái';

    protected string $color = 'warning';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        $statuses = ['draft', 'pending', 'approved', 'published', 'unpublished', 'rejected'];
        $labels = ['Nháp', 'Chờ duyệt', 'Đã duyệt', 'Đã xuất bản', 'Đã gỡ', 'Từ chối'];
        $colors = [
            'rgba(100, 116, 139, 0.8)',  // draft - slate
            'rgba(234, 179, 8, 0.8)',    // pending - yellow
            'rgba(14, 165, 233, 0.8)',   // approved - sky
            'rgba(34, 197, 94, 0.8)',    // published - green
            'rgba(249, 115, 22, 0.8)',   // unpublished - orange
            'rgba(239, 68, 68, 0.8)',    // rejected - red
        ];

        $counts = Course::query()
            ->whereNull('deleted_at')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $data = array_map(fn (string $status) => (int) ($counts[$status] ?? 0), $statuses);

        return [
            'datasets' => [
                [
                    'label' => 'Số khóa học',
                    'data' => $data,
                    'backgroundColor' => $colors,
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
