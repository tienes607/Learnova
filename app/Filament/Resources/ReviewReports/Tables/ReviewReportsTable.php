<?php

namespace App\Filament\Resources\ReviewReports\Tables;

use App\Models\ReviewReport;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ReviewReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('review_id')
                    ->label('Mã Review')
                    ->copyable(),

                TextColumn::make('reporter.name')
                    ->label('Người báo cáo')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('reason')
                    ->label('Lý do')
                    ->limit(60),

                BadgeColumn::make('status')
                    ->label('Trạng thái')
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'resolved',
                        'secondary' => 'dismissed',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Chờ xử lý',
                        'resolved' => 'Đã xử lý',
                        'dismissed' => 'Bỏ qua',
                        default => $state,
                    }),

                TextColumn::make('resolver.name')
                    ->label('Người xử lý')
                    ->placeholder('Chưa xử lý'),

                TextColumn::make('resolved_at')
                    ->label('Thời gian xử lý')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Chưa xử lý')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'pending' => 'Chờ xử lý',
                        'resolved' => 'Đã xử lý',
                        'dismissed' => 'Bỏ qua',
                    ]),
            ])
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Xem'),

                    Action::make('resolve_remove')
                        ->label('Gỡ Review')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->modalHeading('Gỡ Review vi phạm')
                        ->modalDescription('Review sẽ bị ẩn. Vui lòng nhập kết quả xử lý.')
                        ->form([
                            Textarea::make('resolution')
                                ->label('Kết quả xử lý')
                                ->required()
                                ->rows(3)
                                ->placeholder('Mô tả kết quả xử lý báo cáo...'),
                        ])
                        ->visible(fn (ReviewReport $record): bool => $record->status === 'pending')
                        ->action(function (ReviewReport $record, array $data): void {
                            $record->update([
                                'status' => 'resolved',
                                'resolved_by' => auth()->id(),
                                'resolved_at' => now(),
                                'resolution' => $data['resolution'],
                            ]);

                            if ($record->review && $record->review->deleted_at === null) {
                                $record->review->update([
                                    'status' => 'deleted',
                                    'deleted_at' => now(),
                                ]);
                            }

                            Notification::make()
                                ->title('Xử lý báo cáo thành công.')
                                ->success()
                                ->send();
                        }),

                    Action::make('dismiss')
                        ->label('Bỏ qua')
                        ->icon('heroicon-o-x-circle')
                        ->color('secondary')
                        ->requiresConfirmation()
                        ->modalHeading('Bỏ qua báo cáo')
                        ->modalDescription('Báo cáo này sẽ được đánh dấu là không hợp lệ.')
                        ->modalSubmitActionLabel('Bỏ qua')
                        ->visible(fn (ReviewReport $record): bool => $record->status === 'pending')
                        ->action(function (ReviewReport $record): void {
                            $record->update([
                                'status' => 'dismissed',
                                'resolved_by' => auth()->id(),
                                'resolved_at' => now(),
                            ]);

                            Notification::make()
                                ->title('Đã bỏ qua báo cáo.')
                                ->success()
                                ->send();
                        }),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
