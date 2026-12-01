<?php

namespace App\Filament\Widgets;

class EnrollmentCategoryDistributionWidget extends CategoryDistributionWidget
{
    protected string $view = 'filament.widgets.enrollment-category-distribution';

    protected ?string $heading = 'Cơ cấu ghi danh theo danh mục';

    protected ?string $description = 'Các khóa học đã xuất bản';

    protected static ?int $sort = 6;

    protected bool $alwaysFilterByDate = true;

    /**
     * @return list<array{label: string, count: int, percentage: float, color: string}>
     */
    protected function getLegendItems(): array
    {
        $data = $this->getCachedData();
        $dataset = $data['datasets'][0] ?? [];
        $counts = $dataset['data'] ?? [];
        $total = array_sum($counts);

        return array_map(
            fn (string $label, int $count, string $color): array => [
                'label' => $label,
                'count' => $count,
                'percentage' => $count / $total * 100,
                'color' => $color,
            ],
            $data['labels'] ?? [],
            $counts,
            $dataset['backgroundColor'] ?? [],
        );
    }
}
