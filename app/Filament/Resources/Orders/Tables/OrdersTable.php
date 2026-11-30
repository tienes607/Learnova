<?php

namespace App\Filament\Resources\Orders\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')
                    ->label('Mã đơn hàng')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                TextColumn::make('buyer.name')
                    ->label('Học viên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('course_title')
                    ->label('Tên khóa học')
                    ->searchable()
                    ->limit(35),

                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->money('VND')
                    ->sortable(),

                BadgeColumn::make('status')
                    ->label('Trạng thái đơn')
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'paid',
                        'danger' => fn (string $state): bool => in_array($state, ['cancelled', 'expired']),
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Chờ thanh toán',
                        'paid' => 'Đã thanh toán',
                        'cancelled' => 'Đã hủy',
                        'expired' => 'Đã hết hạn',
                        default => $state,
                    }),

                TextColumn::make('payments.status')
                    ->label('Trạng thái TT')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'pending' => 'Đang xử lý',
                        'succeeded' => 'Thành công',
                        'failed' => 'Thất bại',
                        'refunded' => 'Hoàn tiền',
                        null => 'Chưa có',
                        default => $state,
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'succeeded' => 'success',
                        'failed' => 'danger',
                        'refunded' => 'warning',
                        default => 'secondary',
                    }),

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
                    ->label('Trạng thái đơn hàng')
                    ->options([
                        'pending' => 'Chờ thanh toán',
                        'paid' => 'Đã thanh toán',
                        'cancelled' => 'Đã hủy',
                        'expired' => 'Đã hết hạn',
                    ]),
            ])
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết'),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => route('filament.admin.resources.orders.view', ['record' => $record]));
    }
}
