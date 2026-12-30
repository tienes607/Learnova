<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Order;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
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
                    ->state(fn (Order $record): ?PaymentDisplayStatus => PaymentDisplayStatus::forOrder($record))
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
                SelectFilter::make('payment_status')
                    ->label('Trạng thái thanh toán')
                    ->options(['none' => 'Chưa có giao dịch'] + collect(PaymentDisplayStatus::cases())
                        ->mapWithKeys(fn (PaymentDisplayStatus $status): array => [$status->value => $status->getLabel()])->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? '';

                        return $value === 'none' ? $query->doesntHave('payments')
                            : (PaymentDisplayStatus::tryFrom($value)?->filterOrders($query) ?? $query);
                    }),
                Filter::make('amount')->label('Khoảng tiền')->columns(2)
                    ->schema([
                        TextInput::make('min')->label('Từ (₫)')->integer()->minValue(0),
                        TextInput::make('max')->label('Đến (₫)')->integer()->minValue(0),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['min'] ?? null), fn (Builder $q): Builder => $q->where('amount', '>=', $data['min']))
                        ->when(filled($data['max'] ?? null), fn (Builder $q): Builder => $q->where('amount', '<=', $data['max'])))
                    ->indicateUsing(fn (array $data): array => self::rangeIndicators($data, 'min', 'max', 'Số tiền')),
                Filter::make('created_at')->label('Ngày tạo')->columns(2)
                    ->schema([
                        DatePicker::make('from')->label('Tạo từ ngày'),
                        DatePicker::make('until')->label('Đến hết ngày'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['from'] ?? null), fn (Builder $q): Builder => $q->where('created_at', '>=', $data['from'].' 00:00:00'))
                        ->when(filled($data['until'] ?? null), fn (Builder $q): Builder => $q->where('created_at', '<=', $data['until'].' 23:59:59.999999')))
                    ->indicateUsing(fn (array $data): array => self::rangeIndicators($data, 'from', 'until', 'Ngày tạo')),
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

    /** @return array<string, string> */
    private static function rangeIndicators(array $data, string $start, string $end, string $label): array
    {
        return array_filter([
            $start => filled($data[$start] ?? null) ? $label.' từ '.$data[$start] : null,
            $end => filled($data[$end] ?? null) ? $label.' đến '.$data[$end] : null,
        ]);
    }
}
