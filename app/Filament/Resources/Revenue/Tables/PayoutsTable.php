<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Models\Payout;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PayoutsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('payout_number')
                    ->label('Mã chi trả')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                TextColumn::make('instructor.name')
                    ->label('Giảng viên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->money('VND')
                    ->sortable(),

                TextColumn::make('method')
                    ->label('Phương thức')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'bank_transfer' => 'Chuyển khoản',
                        default => $state,
                    }),

                BadgeColumn::make('status')
                    ->label('Trạng thái')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Chờ xử lý',
                        'completed' => 'Đã chi',
                        'confirmed' => 'Đã xác nhận',
                        'failed' => 'Thất bại',
                        'cancelled' => 'Đã hủy',
                        default => $state,
                    })
                    ->colors([
                        'warning' => 'pending',
                        'success' => fn (string $state): bool => in_array($state, ['completed', 'confirmed']),
                        'danger' => 'failed',
                        'secondary' => 'cancelled',
                    ]),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('confirmed_at')
                    ->label('Ngày xác nhận')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Chưa xác nhận')
                    ->sortable(),

                TextColumn::make('paid_at')
                    ->label('Ngày chi trả')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Chưa chi trả')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'pending' => 'Chờ xử lý',
                        'completed' => 'Đã chi',
                        'confirmed' => 'Đã xác nhận',
                        'failed' => 'Thất bại',
                        'cancelled' => 'Đã hủy',
                    ]),
            ])
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết'),

                    Action::make('confirm_payout')
                        ->label('Xác nhận đã chi')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (Payout $record): bool => $record->status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Xác nhận đã chi trả')
                        ->modalDescription('Xác nhận rằng khoản chi trả này đã được thực hiện thành công?')
                        ->modalSubmitActionLabel('Xác nhận')
                        ->action(function (Payout $record): void {
                            $record->update([
                                'status' => 'completed',
                                'confirmed_by' => auth()->id(),
                                'confirmed_at' => now(),
                                'paid_at' => now(),
                            ]);

                            Notification::make()
                                ->title('Đã xác nhận chi trả thành công.')
                                ->success()
                                ->send();
                        }),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
