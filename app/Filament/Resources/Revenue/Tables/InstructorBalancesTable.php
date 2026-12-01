<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Models\User;
use App\Services\InstructorRevenueSummary;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InstructorBalancesTable
{
    public static function configure(Table $table): Table
    {
        $summary = app(InstructorRevenueSummary::class);

        return $table
            ->heading($summary->environment() === 'sandbox' ? 'Số dư thử nghiệm' : 'Số dư giảng viên')
            ->modifyQueryUsing(fn (Builder $query): Builder => $summary->withBalances($query))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('name')->label('Họ và tên')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable()->sortable(),
                TextColumn::make('earned')->label('Tổng thu nhập')
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['earned'])),
                TextColumn::make('paid')->label('Đã chi trả')
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['paid'])),
                TextColumn::make('pending_payout')->label('Đang giữ cho chi trả')
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['pending_payout'])),
                TextColumn::make('available')->label('Số dư khả dụng')
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['available'])),
                TextColumn::make('payout_restriction')
                    ->label('Trạng thái chi trả')
                    ->state(function (User $record) use ($summary): string {
                        $balance = $summary->fromBalances($record);

                        return match (true) {
                            $balance['requires_review'] => 'Cần kiểm tra dữ liệu số dư',
                            ! $record->canReceivePayouts() => 'Đang hạn chế chi trả',
                            $balance['available'] === '0' => 'Đang chờ số dư khả dụng',
                            default => 'Có thể chi trả',
                        };
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Có thể chi trả' => 'success',
                        'Đang chờ số dư khả dụng' => 'gray',
                        default => 'warning',
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết'),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('name');
    }
}
