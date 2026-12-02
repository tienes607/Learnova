<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use Closure;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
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
            ->description('Mỗi dòng là một giao dịch. Số tiền chờ chi và đã chi được tính theo trạng thái hiện tại của các lệnh chi trả.')
            ->queryStringIdentifier('revenueAllocations')
            ->query(fn (): Builder => $this->filterDateRange(RevenueAllocation::query(), 'recognized_at')
                ->when($instructorId, fn (Builder $query): Builder => $query->where('instructor_id', $instructorId))
                ->when($this->courseId(), fn (Builder $query, int $courseId): Builder => $query->whereHas(
                    'payment.order', fn (Builder $orders): Builder => $orders->where('course_id', $courseId),
                ))
                ->withSum(['payoutItems as pending_amount' => $this->payoutItemsWithStatuses(Payout::OPEN_STATUSES)], 'amount')
                ->withSum(['payoutItems as paid_amount' => $this->payoutItemsWithStatuses(['succeeded'])], 'amount')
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
                TextColumn::make('pending_amount')
                    ->label('Trong lệnh chờ chi')
                    ->default(0)
                    ->money('VND'),
                TextColumn::make('paid_amount')
                    ->label('Đã chi trả')
                    ->default(0)
                    ->money('VND'),
                TextColumn::make('availability_status')
                    ->label('Thời gian chờ')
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
            ->filters([
                SelectFilter::make('payout_amount')
                    ->label('Tình hình chi trả')
                    ->placeholder('Tất cả giao dịch')
                    ->options([
                        'pending' => 'Có tiền chờ chi',
                        'paid' => 'Có tiền đã chi',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'pending' => $query->whereHas('payoutItems', $this->payoutItemsWithStatuses(Payout::OPEN_STATUSES)),
                        'paid' => $query->whereHas('payoutItems', $this->payoutItemsWithStatuses(['succeeded'])),
                        default => $query,
                    }),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->defaultSort('recognized_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có khoản doanh thu được chia.');
    }

    /** @param  list<string>  $statuses */
    private function payoutItemsWithStatuses(array $statuses): Closure
    {
        return fn (Builder $items): Builder => $items->whereHas('payout', fn (Builder $payouts): Builder => $payouts
            ->whereIn('status', $statuses)
            ->whereColumn('payouts.instructor_id', 'revenue_allocations.instructor_id')
            ->where('environment', Payment::query()->select('environment')->whereColumn('payments.id', 'revenue_allocations.payment_id')));
    }
}
