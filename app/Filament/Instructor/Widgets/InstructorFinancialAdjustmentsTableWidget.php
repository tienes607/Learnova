<?php

namespace App\Filament\Instructor\Widgets;

use App\Models\FinancialAdjustment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class InstructorFinancialAdjustmentsTableWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Điều chỉnh tài chính';

    public function table(Table $table): Table
    {
        $filters = $this->pageFilters;
        $query = FinancialAdjustment::query()
            ->whereHas('allocation', fn (Builder $query): Builder => $query->where('instructor_id', auth()->id()))
            ->with(['allocation.payment.order'])
            ->when(filled($filters['startDate'] ?? null), fn (Builder $query): Builder => $query->whereDate('effective_at', '>=', $filters['startDate']))
            ->when(filled($filters['endDate'] ?? null), fn (Builder $query): Builder => $query->whereDate('effective_at', '<=', $filters['endDate']))
            ->when(filled($filters['courseId'] ?? null), fn (Builder $query): Builder => $query->whereHas(
                'allocation.payment.order',
                fn (Builder $orderQuery): Builder => $orderQuery->where('course_id', $filters['courseId']),
            ));

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('allocation.payment.order.order_number')
                    ->label('Mã đơn hàng'),
                TextColumn::make('allocation.payment.order.course_title')
                    ->label('Khóa học')
                    ->placeholder('Khóa học không còn tồn tại'),
                TextColumn::make('kind')
                    ->label('Loại điều chỉnh')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'manual' => 'Điều chỉnh thủ công',
                        'reversal' => 'Đảo điều chỉnh',
                        'gateway_fee_confirmation' => 'Xác nhận phí cổng',
                        default => 'Khác',
                    }),
                TextColumn::make('reason')
                    ->label('Lý do')
                    ->wrap(),
                TextColumn::make('instructor_delta')
                    ->label('Số tiền điều chỉnh')
                    ->formatStateUsing(fn (string $state): string => ((float) $state > 0 ? '+' : '').number_format((float) $state, 0, ',', '.').' ₫')
                    ->color(fn (string $state): string => (float) $state < 0 ? 'danger' : 'success'),
                TextColumn::make('effective_status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(fn (FinancialAdjustment $record): string => $record->effective_at->lte(now()) ? 'effective' : 'upcoming')
                    ->formatStateUsing(fn (string $state): string => $state === 'effective' ? 'Đã áp dụng' : 'Chờ hiệu lực')
                    ->color(fn (string $state): string => $state === 'effective' ? 'success' : 'warning'),
                TextColumn::make('effective_at')
                    ->label('Ngày hiệu lực')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('effective_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có điều chỉnh tài chính.');
    }
}
