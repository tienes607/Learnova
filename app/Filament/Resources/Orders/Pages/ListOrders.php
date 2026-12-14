<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\HasTableWidthToggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListOrders extends ListRecords
{
    use HasTableWidthToggle;

    protected static string $resource = OrderResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected bool $orderLoadFailed = false;

    public function getTableRecords(): Collection|Paginator|CursorPaginator
    {
        try {
            return parent::getTableRecords();
        } catch (QueryException $exception) {
            report($exception);

            $this->orderLoadFailed = true;

            return $this->cachedTableRecords = new LengthAwarePaginator([], 0, 1);
        }
    }

    public function getOrdersEmptyStateHeading(): string
    {
        if ($this->orderLoadFailed) {
            return 'Không thể tải danh sách đơn hàng.';
        }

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
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),
            'paid' => Tab::make('Đã thanh toán')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),
            'cancelled' => Tab::make('Đã hủy')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelled')),
            'expired' => Tab::make('Đã hết hạn')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'expired')),
        ];
    }
}
