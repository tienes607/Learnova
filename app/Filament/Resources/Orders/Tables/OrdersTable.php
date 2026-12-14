<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Order;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['settledPayment', 'reconciliationPayment', 'latestPayment']))
            ->columns([
                TextColumn::make('order_number')
                    ->label('Mã đơn hàng')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                TextColumn::make('buyer.name')
                    ->label('Học viên')
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->placeholder('Tài khoản đã xóa'),

                TextColumn::make('course_title')
                    ->label('Tên khóa học')
                    ->searchable()
                    ->limit(35),

                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->money('VND')
                    ->sortable(),

                TextColumn::make('status')
                    ->state(fn (Order $record): string => $record->effectiveStatus())
                    ->label('Trạng thái đơn hàng')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        'cancelled', 'expired' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Chờ thanh toán',
                        'paid' => 'Đã thanh toán',
                        'cancelled' => 'Đã hủy',
                        'expired' => 'Đã hết hạn',
                        default => $state,
                    }),

                TextColumn::make('payment_status')
                    ->label('Trạng thái thanh toán')
                    ->state(function (Order $record): ?PaymentDisplayStatus {
                        $payment = $record->settledPayment ?? $record->reconciliationPayment ?? $record->latestPayment;

                        return $payment === null ? null : PaymentDisplayStatus::forPayment($payment, $record->settled_payment_id);
                    })
                    ->badge()
                    ->description(fn (Order $record): ?string => match (true) {
                        $record->settledPayment !== null => 'Giao dịch đã chốt',
                        $record->reconciliationPayment !== null => 'Giao dịch đối soát',
                        $record->latestPayment !== null => 'Lần thanh toán gần nhất',
                        default => null,
                    })
                    ->placeholder('Chưa có giao dịch'),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('paid_at')
                    ->label('Ngày thanh toán')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('Chưa thanh toán'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->withEffectiveStatus($data['value']) : $query)
                    ->label('Trạng thái đơn hàng')
                    ->options([
                        'pending' => 'Chờ thanh toán',
                        'paid' => 'Đã thanh toán',
                        'cancelled' => 'Đã hủy',
                        'expired' => 'Đã hết hạn',
                    ]),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết'),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->emptyStateHeading(fn (ListOrders $livewire): string => $livewire->getOrdersEmptyStateHeading())
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record]));
    }
}
