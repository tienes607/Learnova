<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Models\Payout;
use App\Services\InstructorRevenueSummary;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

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
                SelectFilter::make('status')->label('Trạng thái')->options(Payout::STATUS_LABELS),
            ])
            ->recordActions([ViewAction::make()->label('Chi tiết')])
            ->defaultSort('created_at', 'desc');
    }
}
