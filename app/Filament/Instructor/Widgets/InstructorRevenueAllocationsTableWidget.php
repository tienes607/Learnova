<?php

namespace App\Filament\Instructor\Widgets;

use App\Models\RevenueAllocation;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class InstructorRevenueAllocationsTableWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Doanh thu được chia';

    public function table(Table $table): Table
    {
        $filters = $this->pageFilters;
        $query = RevenueAllocation::query()
            ->where('instructor_id', auth()->id())
            ->with(['payment.order'])
            ->when(filled($filters['startDate'] ?? null), fn (Builder $query): Builder => $query->whereDate('recognized_at', '>=', $filters['startDate']))
            ->when(filled($filters['endDate'] ?? null), fn (Builder $query): Builder => $query->whereDate('recognized_at', '<=', $filters['endDate']))
            ->when(filled($filters['courseId'] ?? null), fn (Builder $query): Builder => $query->whereHas(
                'payment.order',
                fn (Builder $orderQuery): Builder => $orderQuery->where('course_id', $filters['courseId']),
            ));

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('payment.order.order_number')
                    ->label('Mã đơn hàng')
                    ->searchable(),
                TextColumn::make('payment.order.course_title')
                    ->label('Khóa học')
                    ->placeholder('Khóa học không còn tồn tại'),
                TextColumn::make('basis_amount')
                    ->label('Căn cứ tính')
                    ->money('VND')
                    ->sortable(),
                TextColumn::make('instructor_rate')
                    ->label('Tỷ lệ chia')
                    ->formatStateUsing(fn (string $state): string => number_format((float) $state * 100, 2, ',', '.').' %'),
                TextColumn::make('instructor_amount')
                    ->label('Tiền được hưởng')
                    ->money('VND')
                    ->sortable(),
                TextColumn::make('availability_status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(fn (RevenueAllocation $record): string => $record->eligible_at->lte(now()) ? 'eligible' : 'held')
                    ->formatStateUsing(fn (string $state): string => $state === 'eligible' ? 'Đủ điều kiện chi trả' : 'Chưa đến hạn')
                    ->color(fn (string $state): string => $state === 'eligible' ? 'success' : 'warning'),
                TextColumn::make('eligible_at')
                    ->label('Đủ điều kiện từ')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('recognized_at')
                    ->label('Ngày ghi nhận')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('recognized_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có khoản doanh thu được chia.');
    }
}
