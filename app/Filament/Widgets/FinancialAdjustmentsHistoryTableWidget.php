<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialAdjustmentsHistoryTableWidget extends CashFlowHistoryTableWidget
{
    public function table(Table $table): Table
    {
        $instructorId = $this->instructorId();

        return $table
            ->heading('Điều chỉnh tài chính')
            ->queryStringIdentifier('financialAdjustments')
            ->query(fn (): Builder => $this->filterDateRange(FinancialAdjustment::query(), 'effective_at')
                ->when($instructorId, fn (Builder $query): Builder => $query->whereHas(
                    'allocation', fn (Builder $allocations): Builder => $allocations->where('instructor_id', $instructorId)
                        ->whereRelation('payment', 'environment', Payment::revenueEnvironment()),
                ))
                ->when($this->courseId(), fn (Builder $query, int $courseId): Builder => $query->whereHas(
                    'allocation.payment.order', fn (Builder $orders): Builder => $orders->where('course_id', $courseId),
                ))
                ->with([
                    'allocation:id,instructor_id,payment_id',
                    'allocation.payment:id,order_id,provider_transaction_id',
                    'allocation.payment.order:id,course_title,order_number',
                ])
                ->when($instructorId === null, fn (Builder $query): Builder => $query->with([
                    'allocation.instructor' => fn (BelongsTo $users): Builder => $users->getQuery()->withTrashed()->select('id', 'name'),
                ])))
            ->columns([
                TextColumn::make('allocation.instructor.name')
                    ->label('Giảng viên')
                    ->visible($instructorId === null),
                TextColumn::make('allocation.payment.provider_transaction_id')
                    ->label('Mã giao dịch')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('allocation.payment.order.order_number')
                    ->label('Mã đơn hàng')
                    ->searchable(),
                TextColumn::make('allocation.payment.order.course_title')
                    ->label('Khóa học')
                    ->wrap(),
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
                    ->dateTime('d/m/Y H:i', CashFlowHistoryFilters::TIMEZONE)
                    ->sortable(),
            ])
            ->defaultSort('effective_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có điều chỉnh tài chính.');
    }
}
