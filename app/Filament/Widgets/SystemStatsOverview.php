<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueStats;
use App\Filament\Pages\SystemStats;
use App\Services\AdminSystemStatsMetrics;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

class SystemStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return SystemStats::canAccess();
    }

    public function content(Schema $schema): Schema
    {
        try {
            $metrics = app(AdminSystemStatsMetrics::class)->getMetrics($this->pageFilters);
        } catch (QueryException $exception) {
            report($exception);

            return $schema->components([
                EmptyState::make('Không thể tải thống kê hệ thống.')
                    ->description('Truy vấn có thể đã quá thời gian phản hồi. Vui lòng tải lại báo cáo.')
                    ->icon(Heroicon::OutlinedClock)
                    ->footer([Action::make('retry')->label('Tải lại báo cáo')->action('$refresh')]),
            ]);
        }

        $updatedAt = CarbonImmutable::createFromTimestamp($metrics['generated_at'], 'Asia/Ho_Chi_Minh');
        $scope = filled($this->pageFilters['startDate'] ?? null) || filled($this->pageFilters['endDate'] ?? null)
            ? 'Số liệu trong khoảng đã chọn'
            : 'Số liệu toàn kỳ';

        return $schema->components([
            Section::make('Tổng quan vận hành')
                ->description($scope.', tổng hợp lúc '.$updatedAt->format('H:i d/m/Y').' (giờ Việt Nam). Kết quả được lưu trong 5 phút.')
                ->contained(false)
                ->gridContainer()
                ->columns(['md' => 3])
                ->schema([
                    Stat::make('Người dùng', number_format($metrics['total_users'], 0, ',', '.'))
                        ->description('Học viên, giảng viên và quản trị viên')
                        ->icon(Heroicon::OutlinedUsers),
                    Stat::make('Khóa học', number_format($metrics['total_courses'], 0, ',', '.'))
                        ->description('Khóa học chưa xóa')
                        ->icon(Heroicon::OutlinedBookOpen),
                    Stat::make('Đơn hàng', number_format($metrics['total_orders'], 0, ',', '.'))
                        ->description('Gồm cả đơn chờ, đã hủy và hết hạn')
                        ->icon(Heroicon::OutlinedShoppingBag),
                ]),
            View::make('filament.widgets.system-financial-summary')->viewData([
                'rows' => [
                    'Thanh toán đã xác minh' => [
                        'count' => $metrics['verified_payment_count'],
                        'amount' => $this->formatVnd($metrics['verified_payment_total']),
                    ],
                    'Hoàn tiền ngoài hệ thống' => [
                        'count' => $metrics['external_refund_count'],
                        'amount' => $this->formatVnd($metrics['external_refund_total']),
                    ],
                    'Điều chỉnh thủ công' => [
                        'count' => $metrics['manual_adjustment_count'],
                        'amount' => $this->formatVnd($metrics['manual_adjustment_total']),
                    ],
                    'Đảo điều chỉnh' => [
                        'count' => $metrics['reversal_adjustment_count'],
                        'amount' => $this->formatVnd($metrics['reversal_adjustment_total']),
                    ],
                ],
                'revenueReportUrl' => RevenueStats::getUrl(),
            ]),
        ]);
    }

    private function formatVnd(string $amount): string
    {
        $wholeDong = Str::before($amount, '.');

        return preg_replace('/\B(?=(?:\d{3})+$)/', '.', $wholeDong).' ₫';
    }
}
