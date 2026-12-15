<?php

namespace App\Filament\Resources\Revenue\Schemas;

use App\Models\Payout;
use Closure;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PayoutItemsEntry
{
    /** @param  (Closure(Builder): Builder)|null  $filterItems */
    public static function make(?Closure $filterItems = null): RepeatableEntry
    {
        return RepeatableEntry::make('items')
            ->label('Các khoản trong lệnh chi trả')
            ->state(fn (Payout $record): Collection => $record->items()->getQuery()
                ->when($filterItems !== null, $filterItems)
                ->with([
                    'allocation:id,payment_id',
                    'allocation.payment:id,order_id,provider_transaction_id',
                    'allocation.payment.order:id,order_number,course_title',
                ])
                ->orderBy('id')
                ->get())
            ->placeholder('Chưa có khoản phân bổ trong lệnh chi trả này.')
            ->schema([
                TextEntry::make('allocation.payment.order.course_title')->label('Khóa học'),
                TextEntry::make('allocation.payment.provider_transaction_id')->label('Mã giao dịch')->placeholder('—'),
                TextEntry::make('allocation.payment.order.order_number')->label('Mã đơn hàng'),
                TextEntry::make('amount')->label('Số tiền trong lệnh')->money('VND'),
            ])
            ->columns(2);
    }
}
