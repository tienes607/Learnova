<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class InstructorBalancesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Họ và tên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('total_earned')
                    ->label('Tổng thu nhập')
                    ->state(fn (User $record): float => (float) RevenueAllocation::where('instructor_id', $record->id)->sum('net_instructor_amount'))
                    ->money('VND'),

                TextColumn::make('total_paid')
                    ->label('Đã chi trả')
                    ->state(fn (User $record): float => (float) Payout::where('instructor_id', $record->id)->whereIn('status', ['completed', 'confirmed'])->sum('amount'))
                    ->money('VND'),

                TextColumn::make('available_balance')
                    ->label('Số dư khả dụng')
                    ->state(function (User $record): float {
                        $totalEarned = (float) RevenueAllocation::where('instructor_id', $record->id)->sum('net_instructor_amount');
                        $totalPaid = (float) Payout::where('instructor_id', $record->id)->whereIn('status', ['completed', 'confirmed'])->sum('amount');

                        return $totalEarned - $totalPaid;
                    })
                    ->money('VND'),

                BadgeColumn::make('status')
                    ->label('Trạng thái')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Hoạt động',
                        'locked' => 'Bị khóa',
                        default => $state,
                    })
                    ->colors([
                        'success' => 'active',
                        'danger' => 'locked',
                    ]),
            ])
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết'),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('name');
    }
}
