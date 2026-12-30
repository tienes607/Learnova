<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\OperationsMonitor;
use App\Filament\Pages\ReconciliationCenter;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Support\HandlesStatsLoadFailures;
use App\Filament\Support\ReconciliationCases;
use App\Services\AdminDashboardNavigationMetrics;
use App\Services\OperationsReport;
use App\Services\VnpayReconciliationMonitor;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TodayTasksWidget extends StatsOverviewWidget
{
    use HandlesStatsLoadFailures;
    use InteractsWithPageFilters;

    protected static ?int $sort = 0;

    protected ?string $heading = 'Việc cần xử lý hôm nay';

    protected ?string $description = 'Các việc đang mở, kể cả tồn đọng từ ngày trước.';

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return ReconciliationCenter::canAccess();
    }

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $cases = ReconciliationCases::queries();
        $stats = [];
        if (isset($cases['duplicate'])) {
            if (OperationsMonitor::canAccess()) {
                $stats[] = $this->task('Đơn thất bại liên tiếp', app(OperationsReport::class)->repeatedFailures()->count(),
                    'Từ 3 lần trong một giờ', OperationsMonitor::getUrl(['queue' => 'failures']));
            }

            $stats[] = $this->task('Giao dịch trùng', $cases['duplicate']->count(), 'Kiểm tra chứng từ hoàn tiền',
                ReconciliationCenter::getUrl(['group' => 'duplicate']));
            $stats[] = $this->task('Chờ quá 24 giờ', $cases['unverified']->overdueVnpay()->count(), 'Đối chiếu kết quả với VNPAY',
                ReconciliationCenter::getUrl(['group' => 'unverified']));
            $stats[] = $this->task('Thanh toán muộn', $cases['late']->count(), 'Xem xét quyền học hoặc hoàn tiền',
                ReconciliationCenter::getUrl(['group' => 'late']));
            $stats[] = $this->task('Chưa chia doanh thu', $cases['unallocated']->count(), 'Kiểm tra chính sách chia',
                ReconciliationCenter::getUrl(['group' => 'unallocated']));
        }

        if (isset($cases['payout'])) {
            $open = app(AdminDashboardNavigationMetrics::class)->pendingPayouts();
            $overdue = (clone $open)->where('created_at', '<', now()->subDay())->count();
            $stats[] = $this->task('Lệnh chi cần xử lý', $open->count(), $overdue.' lệnh chờ quá 24 giờ',
                PayoutResource::getUrl());
        }

        $monitor = app(VnpayReconciliationMonitor::class)->status();
        if ($stats !== [] && $monitor['issue'] !== null) {
            array_unshift($stats, Stat::make('Đối soát tự động', 'Cần kiểm tra')
                ->description($monitor['issue'])->color('warning')->url(ReconciliationCenter::getUrl()));
        }

        return $stats;
    }

    private function task(string $label, int $count, string $description, string $url): Stat
    {
        return Stat::make($label, number_format($count))->description($description)
            ->descriptionIcon('heroicon-m-arrow-right')->color($count ? 'warning' : 'gray')->url($url);
    }
}
