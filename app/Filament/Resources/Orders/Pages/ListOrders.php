<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\HasTableWidthToggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    use HandlesTableLoadFailures;
    use HasTableWidthToggle;

    protected static string $resource = OrderResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    public function getOrdersEmptyStateHeading(): string
    {
        if (filled($this->getTableSearch()) || $this->activeTab !== 'all' || $this->getTable()->getActiveFiltersCount() > 0) {
            return 'Không tìm thấy đơn hàng phù hợp.';
        }

        return 'Chưa có dữ liệu đơn hàng.';
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tất cả'),
            'pending' => Tab::make('Chờ thanh toán')
                ->modifyQueryUsing(fn (Builder $query) => $query->withEffectiveStatus('pending')),
            'paid' => Tab::make('Đã thanh toán')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),
            'cancelled' => Tab::make('Đã hủy')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelled')),
            'expired' => Tab::make('Đã hết hạn')
                ->modifyQueryUsing(fn (Builder $query) => $query->withEffectiveStatus('expired')),
        ];
    }
}
