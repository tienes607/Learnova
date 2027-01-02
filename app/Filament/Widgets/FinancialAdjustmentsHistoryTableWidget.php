<?php

namespace App\Filament\Widgets;

use App\Filament\Support\AdjustmentActions;
use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Services\InstructorRevenueSummary;
use Brick\Math\BigInteger;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialAdjustmentsHistoryTableWidget extends CashFlowHistoryTableWidget
{
    public function table(Table $table): Table
    {
        $instructorId = $this->instructorId();
        $delta = fn (string $state, InstructorRevenueSummary $summary): string => (BigInteger::of($state)->isPositive() ? '+' : '').$summary->formatAmount($state);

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
                ->withExists('reversal')->with([
                    'allocation:id,instructor_id,payment_id',
                    'allocation.payment:id,order_id,provider_transaction_id,environment',
                    'allocation.payment.order:id,course_title,order_number',
                ])
                ->when($instructorId === null, fn (Builder $query): Builder => $query->with([
                    'approver' => fn (BelongsTo $users): Builder => $users->getQuery()->withTrashed()->select('id', 'name'),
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
                TextColumn::make('approver.name')->label('Người duyệt')->visible($instructorId === null),
                TextColumn::make('reason')
                    ->label('Lý do')
                    ->wrap(),
                TextColumn::make('instructor_delta')
                    ->label('Số tiền điều chỉnh')->tooltip('Thay đổi phần của giảng viên')
                    ->formatStateUsing($delta)
                    ->color(fn (string $state): string => BigInteger::of($state)->isNegative() ? 'danger' : 'success'),
                TextColumn::make('platform_delta')->label('Phần nền tảng')->formatStateUsing($delta)->visible($instructorId === null),
                TextColumn::make('gateway_fee_delta')->label('Phí cổng')->formatStateUsing($delta)->visible($instructorId === null),
                TextColumn::make('effective_status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(fn (FinancialAdjustment $record): string => match (true) {
                        $record->reversal_exists => 'Đã có bút toán đảo',
                        $record->effective_at->isFuture() => 'Chờ hiệu lực',
                        default => 'Đã áp dụng',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Đã áp dụng' => 'success', 'Chờ hiệu lực' => 'warning', default => 'gray',
                    }),
                TextColumn::make('effective_at')
                    ->label('Ngày hiệu lực')
                    ->dateTime('d/m/Y H:i', CashFlowHistoryFilters::TIMEZONE)
                    ->sortable(),
            ])
            ->recordActions($instructorId === null ? [AdjustmentActions::make('reversal'), AdjustmentActions::download()] : [])
            ->defaultSort('effective_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có điều chỉnh tài chính.');
    }
}
