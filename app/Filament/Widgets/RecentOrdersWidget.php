<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

/**
 * FR-67 / FR-68 — Bảng theo dõi Giao dịch Đơn hàng gần nhất
 *
 * Hiển thị 10 đơn hàng gần nhất để giám sát dòng tiền học phí.
 * FR-68 BR01: Chỉ dữ liệu xác minh thành công được tính là doanh thu.
 */
class RecentOrdersWidget extends BaseWidget
{
    protected static ?string $heading = 'Bảng theo dõi Giao dịch Đơn hàng gần nhất';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Order::query()
                    ->with(['buyer:id,name,email', 'course:id,title'])
                    ->latest()
                    ->limit(10)
            )
            ->columns([
                Tables\Columns\TextColumn::make('order_number')
                    ->label('Mã đơn')
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::Medium)
                    ->color('primary'),

                Tables\Columns\TextColumn::make('course_title')
                    ->label('Khóa học')
                    ->limit(40)
                    ->tooltip(fn (Order $record): string => $record->course_title),

                Tables\Columns\TextColumn::make('buyer.name')
                    ->label('Học viên')
                    ->description(fn (Order $record): ?string => $record->buyer?->email)
                    ->searchable(),

                Tables\Columns\TextColumn::make('amount')
                    ->label('Số tiền')
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 0, ',', '.').' ₫')
                    ->sortable()
                    ->alignRight(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'pending' => 'warning',
                        'cancelled', 'expired' => 'danger',
                        'refunded' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'paid' => 'Đã thanh toán',
                        'pending' => 'Chờ thanh toán',
                        'cancelled' => 'Đã hủy',
                        'expired' => 'Hết hạn',
                        'refunded' => 'Đã hoàn tiền',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Thời gian')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->since(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated(false);
    }
}
