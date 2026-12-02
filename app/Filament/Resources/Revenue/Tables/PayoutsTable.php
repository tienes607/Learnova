<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\Payout;
use App\Services\InstructorRevenueSummary;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PayoutsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->columns([
                TextColumn::make('payout_number')->label('Mã chi trả')->searchable()->sortable()->copyable(),
                TextColumn::make('instructor.name')->label('Giảng viên')->searchable()->sortable(),
                TextColumn::make('external_reference')->label('Mã giao dịch ngân hàng')->searchable()->copyable()->placeholder('—'),
                TextColumn::make('amount')->label('Số tiền')->sortable()
                    ->formatStateUsing(fn (string $state, InstructorRevenueSummary $summary): string => $summary->formatAmount($state)),
                TextColumn::make('method')->label('Phương thức')
                    ->formatStateUsing(fn (string $state): string => $state === 'manual_bank_transfer' ? 'Chuyển khoản thủ công' : $state),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Payout::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (Payout $record): string => $record->statusColor()),
                TextColumn::make('environment')->label('Môi trường')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'sandbox' ? 'Thử nghiệm' : 'Thực tế'),
                TextColumn::make('created_at')->label('Ngày tạo')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
                TextColumn::make('confirmed_at')->label('Ngày xác nhận')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->placeholder('—')->sortable(),
                TextColumn::make('paid_at')->label('Ngày chi trả')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('instructor')
                    ->label('Giảng viên')
                    ->placeholder('Tất cả giảng viên')
                    ->relationship('instructor', 'name', fn (Builder $query): Builder => $query->withTrashed()->has('payouts'))
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')->label('Trạng thái')->options(Payout::STATUS_LABELS),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('startDate')->label('Ngày tạo lệnh từ')
                            ->maxDate(fn (Get $get) => $get('endDate')),
                        DatePicker::make('endDate')->label('Đến ngày')
                            ->minDate(fn (Get $get) => $get('startDate')),
                    ])
                    ->columns(2)
                    ->columnSpan(['md' => 2])
                    ->query(fn (Builder $query, array $data): Builder => CashFlowHistoryFilters::applyDateRange($query, 'created_at', $data))
                    ->indicateUsing(function (array $data): array {
                        $start = CashFlowHistoryFilters::date($data['startDate'] ?? null);
                        $end = CashFlowHistoryFilters::date($data['endDate'] ?? null);

                        return array_filter([
                            'startDate' => $start ? 'Từ '.$start->format('d/m/Y') : null,
                            'endDate' => $end ? 'Đến '.$end->format('d/m/Y') : null,
                        ]);
                    }),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['md' => 2, 'xl' => 4])
            ->deferFilters(false)
            ->recordActions([ViewAction::make()->label('Chi tiết')])
            ->defaultSort('created_at', 'desc');
    }
}
