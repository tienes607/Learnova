<?php

namespace App\Filament\Widgets;

use App\Services\AdminSystemStatsMetrics;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SystemStatsOverview extends StatsOverviewWidget
{
    protected ?string $heading = 'Tổng quan vận hành';

    protected ?string $description = 'Số liệu được lưu tạm trong 5 phút để tải báo cáo nhanh hơn.';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $metrics = app(AdminSystemStatsMetrics::class)->getMetrics();

        return [
            Stat::make('Người dùng', number_format($metrics['total_users'], 0, ',', '.'))
                ->description('Tổng tài khoản trên hệ thống')
                ->icon(Heroicon::OutlinedUsers)
                ->color('primary'),

            Stat::make('Khóa học', number_format($metrics['total_courses'], 0, ',', '.'))
                ->description('Không tính khóa học đã xóa mềm')
                ->icon(Heroicon::OutlinedBookOpen)
                ->color('info'),

            Stat::make('Đơn hàng', number_format($metrics['total_orders'], 0, ',', '.'))
                ->description('Tổng đơn hàng đã ghi nhận')
                ->icon(Heroicon::OutlinedShoppingBag)
                ->color('warning'),

            Stat::make('Thanh toán đã xác minh', $this->formatVnd($metrics['verified_payment_total']))
                ->description(number_format($metrics['verified_payment_count'], 0, ',', '.').' giao dịch đã tất toán')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success'),

            Stat::make('Điều chỉnh thủ công', $this->formatVnd($metrics['manual_adjustment_total']))
                ->description('Tổng số tiền điều chỉnh thủ công đã ghi nhận')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color('gray'),

            Stat::make('Đảo điều chỉnh', $this->formatVnd($metrics['reversal_adjustment_total']))
                ->description('Tổng số tiền đảo bút toán đã ghi nhận')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray'),
        ];
    }

    private function formatVnd(int|float|string $amount): string
    {
        return number_format((float) $amount, 0, ',', '.').' ₫';
    }
}
