<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueStats;
use App\Filament\Support\HandlesStatsLoadFailures;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use App\Services\InstructorRevenueSummary;
use Brick\Math\BigInteger;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BusinessPerformanceOverview extends StatsOverviewWidget
{
    use HandlesStatsLoadFailures;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Hiệu quả kinh doanh';

    protected static ?int $sort = 2;

    protected int|array|null $columns = ['md' => 2, 'xl' => 4];

    public static function canView(): bool
    {
        return RevenueStats::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canView(), 403);
    }

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $metrics = app(RevenueReportMetrics::class)->performance(...RevenueReportDateRange::fromFilters($this->pageFilters ?? []));
        $money = app(InstructorRevenueSummary::class);
        $previous = $metrics['previous_sales'];
        $change = BigInteger::of($metrics['sales'])->minus($previous);
        $growth = $previous === '0' ? 'Chưa có mức so sánh'
            : ($change->isPositive() ? '+' : '').number_format((float) (string) $change / (float) $previous * 100, 1, ',', '.').'%';
        $dates = $metrics['previous_start']->format('d/m/Y').' – '.$metrics['previous_end']->format('d/m/Y');

        return [
            Stat::make('Thanh toán so với kỳ trước', $growth)
                ->description($dates.' · '.$money->formatAmount($previous))
                ->color($change->isNegative() ? 'danger' : 'gray'),
            Stat::make('Nền tảng thực nhận', $money->formatAmount($metrics['platform']))
                ->description($metrics['incomplete']
                    ? $metrics['incomplete'].' giao dịch thiếu phí hoặc chưa đủ dữ liệu phân bổ.'
                    : 'Các giao dịch trong kỳ sau chia, phí và điều chỉnh đến cuối kỳ.')
                ->color($metrics['incomplete'] ? 'warning' : ($metrics['platform'] < 0 ? 'danger' : 'success')),
            Stat::make('Tỷ lệ thanh toán thành công', $this->percentage($metrics['paid'], $metrics['started']))
                ->description("{$metrics['paid']}/{$metrics['started']} đơn tạo trong kỳ đã bắt đầu thanh toán và được xác minh thành công. Mỗi đơn tính một lần."),
            Stat::make('Tỷ lệ bỏ thanh toán', $this->percentage($metrics['abandoned'], $metrics['orders']))
                ->description("{$metrics['abandoned']}/{$metrics['orders']} đơn tạo trong kỳ đã hết hạn mà chưa bắt đầu thanh toán.")
                ->color($metrics['abandoned'] ? 'warning' : 'gray'),
        ];
    }

    private function percentage(int $count, int $total): string
    {
        return $total === 0 ? '—' : number_format($count / $total * 100, 1, ',', '.').'%';
    }
}
