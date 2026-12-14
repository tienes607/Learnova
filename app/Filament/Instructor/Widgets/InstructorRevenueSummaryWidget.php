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

        $revenue = app(InstructorRevenueSummary::class);
        $summary = $revenue->calculate($instructor);

        if ($summary['requires_review']) {
            return [
                Stat::make('Số dư giảng viên', 'Đang kiểm tra')
                    ->description('Dữ liệu số dư cần được kiểm tra. Vui lòng liên hệ quản trị viên.')
                    ->color('warning'),
            ];
        }

        $availableDescription = $summary['payouts_blocked']
            ? 'Tài khoản của bạn đang bị hạn chế chi trả.'
            : 'Đã loại các khoản chưa đến hạn, tranh chấp, đã chi và đang xử lý.';

        return [
            Stat::make('Tiền được hưởng', $revenue->formatAmount($summary['earned']))
                ->description('Khoản phân chia và điều chỉnh đã có hiệu lực')
                ->color('primary'),
            Stat::make('Đã thanh toán', $revenue->formatAmount($summary['paid']))
                ->description('Tổng các lệnh chi trả thành công')
                ->color('success'),
            Stat::make('Số tiền khả dụng', $revenue->formatAmount($summary['available']))
                ->description($availableDescription)
                ->color($summary['payouts_blocked'] ? 'warning' : 'info'),
            Stat::make('Lệnh chi trả đang xử lý', $revenue->formatAmount($summary['pending_payout']))
                ->description('Các lệnh đang chờ hoặc đang được xử lý')
                ->color('warning'),
        ];
    }
}
