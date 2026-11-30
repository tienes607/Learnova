<?php

namespace App\Filament\Instructor\Widgets;

use App\Models\Payout;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class InstructorPayoutsTableWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Lịch sử chi trả';

    public function table(Table $table): Table
    {
        $filters = $this->pageFilters;
        $query = Payout::query()
            ->where('instructor_id', auth()->id())
            ->when(filled($filters['startDate'] ?? null), fn (Builder $query): Builder => $query->whereDate('created_at', '>=', $filters['startDate']))
            ->when(filled($filters['endDate'] ?? null), fn (Builder $query): Builder => $query->whereDate('created_at', '<=', $filters['endDate']))
            ->when(filled($filters['courseId'] ?? null), fn (Builder $query): Builder => $query->whereHas(
                'items.allocation.payment.order',
                fn (Builder $orderQuery): Builder => $orderQuery->where('course_id', $filters['courseId']),
            ));

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('payout_number')
                    ->label('Mã chi trả')
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->money('VND')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'requested' => 'Chờ xử lý',
                        'processing' => 'Đang xử lý',
                        'unknown' => 'Đang đối soát',
                        'succeeded' => 'Đã chi trả',
                        'failed' => 'Thất bại',
                        'cancelled' => 'Đã hủy',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'succeeded' => 'success',
                        'failed', 'cancelled' => 'danger',
                        'requested', 'processing', 'unknown' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('external_reference')
                    ->label('Mã tham chiếu')
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('paid_at')
                    ->label('Ngày thanh toán')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Chưa có lệnh chi trả.');
    }
}
