<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Models\Order;
use Carbon\Carbon;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;

/**
 * FR-67 / FR-68 — Bảng theo dõi Giao dịch Đơn hàng gần nhất
 *
 * Hiển thị 10 đơn hàng gần nhất để giám sát dòng tiền học phí.
 * FR-68 BR01: Chỉ dữ liệu xác minh thành công được tính là doanh thu.
 */
class RecentOrdersWidget extends BaseWidget
{
    use HandlesTableLoadFailures;
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Bảng theo dõi Giao dịch Đơn hàng gần nhất';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    public function table(Table $table): Table
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $orderStatus = $this->pageFilters['orderStatus'] ?? null;
        $categoryId = $this->pageFilters['categoryId'] ?? null;

        return $table
            ->query(
                Order::query()
                    ->with(['buyer:id,name,email', 'course:id,title'])
                    ->when(filled($startDate), fn ($query) => $query->where('created_at', '>=', Carbon::parse((string) $startDate)->startOfDay()))
                    ->when(filled($endDate), fn ($query) => $query->where('created_at', '<=', Carbon::parse((string) $endDate)->endOfDay()))
                    ->when(filled($orderStatus), fn ($query) => $query->withEffectiveStatus($orderStatus))
                    ->when(filled($categoryId), fn ($query) => $query->whereHas(
                        'course',
                        fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
                    ))
                    ->latest()
            )
            ->recordUrl(OrderResource::canViewAny()
                ? fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])
                : null)
            ->columns([
                Tables\Columns\TextColumn::make('order_number')
                    ->label('Mã đơn')
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::Medium)
                    ->color('primary'),

                Tables\Columns\TextColumn::make('buyer.name')
                    ->label('Học viên')
                    ->description(fn (Order $record): ?string => $record->buyer?->email)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->state(fn (Order $record): string => $record->effectiveStatus())
                    ->label('Trạng thái')
                    ->badge()
                    ->icon(fn (string $state): string => match ($state) {
                        'paid' => 'heroicon-m-check-circle',
                        'pending' => 'heroicon-m-arrow-path',
                        'cancelled', 'expired' => 'heroicon-m-x-circle',
                        'refunded' => 'heroicon-m-arrow-uturn-left',
                        default => 'heroicon-m-question-mark-circle',
                    })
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

                Tables\Columns\TextColumn::make('amount')
                    ->label('Số tiền')
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 0, ',', '.').' ₫')
                    ->sortable()
                    ->alignRight(),

                Tables\Columns\TextColumn::make('days_old')
                    ->label('Số ngày')
                    ->state(fn (Order $record): int => (int) $record->created_at->diffInDays(now()))
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state >= 30 => 'warning',
                        $state >= 7 => 'info',
                        default => 'success',
                    })
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('created_at', $direction === 'asc' ? 'desc' : 'asc'))
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('course_title')
                    ->label('Khóa học')
                    ->limit(35)
                    ->tooltip(fn (Order $record): string => $record->course_title ?? '')
                    ->searchable(query: fn ($query, string $search) => $query->whereHas(
                        'course',
                        fn ($q) => $q->where('title', 'like', "%{$search}%")
                    )),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->paginationPageOptions([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }
}
