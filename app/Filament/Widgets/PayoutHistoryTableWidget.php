<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Revenue\Schemas\PayoutItemsEntry;
use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\Payout;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PayoutHistoryTableWidget extends CashFlowHistoryTableWidget
{
    public function table(Table $table): Table
    {
        $instructorId = $this->instructorId();

        return $table
            ->heading('Lịch sử chi trả')
            ->queryStringIdentifier('payouts')
            ->query(fn (): Builder => $this->filterDateRange(Payout::query(), 'created_at')
                ->select('id', 'instructor_id', 'payout_number', 'amount', 'status', 'external_reference', 'created_at', 'paid_at')
                ->when($instructorId, fn (Builder $query): Builder => $query->where('instructor_id', $instructorId))
                ->when($instructorId === null, fn (Builder $query): Builder => $query->with('instructor:id,name'))
                ->when($this->courseId(), fn (Builder $query): Builder => $query
                    ->whereHas('items', $this->filterItems(...))
                    ->withSum(['items as course_amount' => $this->filterItems(...)], 'amount')))
            ->columns([
                TextColumn::make('instructor.name')
                    ->label('Giảng viên')
                    ->visible($instructorId === null),
                TextColumn::make('payout_number')
                    ->label('Mã chi trả')
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('Tổng lệnh chi trả')
                    ->money('VND')
                    ->sortable(),
                TextColumn::make('course_amount')
                    ->label('Số tiền theo khóa học')
                    ->money('VND')
                    ->visible(fn (): bool => $this->courseId() !== null),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Payout::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (Payout $record): string => $record->statusColor()),
                TextColumn::make('external_reference')
                    ->label('Mã tham chiếu')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i', CashFlowHistoryFilters::TIMEZONE)
                    ->sortable(),
                TextColumn::make('paid_at')
                    ->label('Ngày thanh toán')
                    ->dateTime('d/m/Y H:i', CashFlowHistoryFilters::TIMEZONE)
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái lệnh chi trả')->options(Payout::STATUS_LABELS),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                Action::make('viewItems')
                    ->label('Chi tiết')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (Payout $record): string => 'Chi tiết lệnh chi trả '.$record->payout_number)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Đóng')
                    ->schema([PayoutItemsEntry::make($this->filterItems(...))]),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có lệnh chi trả.');
    }

    private function filterItems(Builder $query): Builder
    {
        return $query
            ->when($this->instructorId(), fn (Builder $items, int $instructorId): Builder => $items->whereHas(
                'allocation', fn (Builder $allocations): Builder => $allocations->where('instructor_id', $instructorId),
            ))
            ->when($this->courseId(), fn (Builder $items, int $courseId): Builder => $items->whereHas(
                'allocation.payment.order', fn (Builder $orders): Builder => $orders->where('course_id', $courseId),
            ));
    }
}
