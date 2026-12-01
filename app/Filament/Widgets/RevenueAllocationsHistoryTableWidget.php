<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\RevenueAllocation;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueAllocationsHistoryTableWidget extends CashFlowHistoryTableWidget
{
    public function table(Table $table): Table
    {
        $instructorId = $this->instructorId();

        return $table
            ->heading('Doanh thu được chia')
            ->queryStringIdentifier('revenueAllocations')
            ->query(fn (): Builder => $this->filterDateRange(RevenueAllocation::query(), 'recognized_at')
                ->when($instructorId, fn (Builder $query): Builder => $query->where('instructor_id', $instructorId))
                ->when($this->courseId(), fn (Builder $query, int $courseId): Builder => $query->whereHas(
                    'payment.order', fn (Builder $orders): Builder => $orders->where('course_id', $courseId),
                ))
                ->with([
                    'payment:id,order_id,provider_transaction_id',
                    'payment.order:id,course_title,order_number',
                ])
                ->when($instructorId === null, fn (Builder $query): Builder => $query->with([
                    'instructor' => fn (BelongsTo $users): Builder => $users->getQuery()->withTrashed()->select('id', 'name'),
                ])))
            ->columns([
                TextColumn::make('instructor.name')
                    ->label('Giảng viên')
                    ->visible($instructorId === null),
                TextColumn::make('payment.provider_transaction_id')
                    ->label('Mã giao dịch')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('payment.order.order_number')
                    ->label('Mã đơn hàng')
                    ->searchable(),
                TextColumn::make('payment.order.course_title')
                    ->label('Khóa học')
                    ->wrap(),
                TextColumn::make('basis_amount')
                    ->label('Căn cứ tính')
                    ->money('VND')
                    ->sortable(),
                TextColumn::make('instructor_rate')
                    ->label('Tỷ lệ chia')
                    ->formatStateUsing(fn (string $state): string => rtrim(rtrim(number_format((float) $state * 100, 4, ',', '.'), '0'), ',').' %'),
                TextColumn::make('instructor_amount')
                    ->label('Tiền được hưởng')
                    ->money('VND')
                    ->sortable(),
                TextColumn::make('availability_status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(fn (RevenueAllocation $record): string => $record->eligible_at->lte(now()) ? 'eligible' : 'held')
                    ->formatStateUsing(fn (string $state): string => $state === 'eligible' ? 'Qua thời gian chờ' : 'Chưa đến hạn')
                    ->color(fn (string $state): string => $state === 'eligible' ? 'success' : 'warning'),
                TextColumn::make('eligible_at')
                    ->label('Đủ điều kiện từ')
                    ->dateTime('d/m/Y H:i', CashFlowHistoryFilters::TIMEZONE)
                    ->sortable(),
                TextColumn::make('recognized_at')
                    ->label('Ngày ghi nhận')
                    ->dateTime('d/m/Y H:i', CashFlowHistoryFilters::TIMEZONE)
                    ->sortable(),
            ])
            ->defaultSort('recognized_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có khoản doanh thu được chia.');
    }
}
