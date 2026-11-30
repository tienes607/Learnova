<?php

namespace App\Filament\Instructor\Widgets;

use App\Models\User;
use App\Services\InstructorRevenueSummary;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InstructorRevenueSummaryWidget extends StatsOverviewWidget
{
    protected ?string $heading = 'Tổng quan thu nhập';

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = 4;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $instructor = auth()->user();

        if (! $instructor instanceof User) {
            return [];
        }

        $summary = app(InstructorRevenueSummary::class)->calculate($instructor);
        $availableDescription = $summary['payouts_blocked']
            ? 'Tài khoản của bạn đang bị hạn chế chi trả.'
            : 'Đã loại khoản chưa đến hạn, đã chi trả và đang xử lý.';

        return [
            Stat::make('Tiền được hưởng', $this->formatMoney($summary['earned']))
                ->description('Khoản phân chia và điều chỉnh đã có hiệu lực')
                ->color('primary'),
            Stat::make('Đã thanh toán', $this->formatMoney($summary['paid']))
                ->description('Tổng các lệnh chi trả thành công')
                ->color('success'),
            Stat::make('Số tiền khả dụng', $this->formatMoney($summary['available']))
                ->description($availableDescription)
                ->color($summary['payouts_blocked'] ? 'warning' : 'info'),
            Stat::make('Lệnh chi trả đang xử lý', $this->formatMoney($summary['pending_payout']))
                ->description('Các lệnh đang chờ hoặc đang được xử lý')
                ->color('warning'),
        ];
    }

    private function formatMoney(float $amount): string
    {
        return number_format($amount, 0, ',', '.').' ₫';
    }
}
