<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Models\Review;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('enrollment.learner.name')
                    ->label('Học viên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('enrollment.course.title')
                    ->label('Khóa học')
                    ->searchable()
                    ->limit(40),

                BadgeColumn::make('rating')
                    ->label('Rating')
                    ->colors([
                        'danger' => fn (int $state): bool => $state <= 2,
                        'warning' => fn (int $state): bool => $state === 3,
                        'success' => fn (int $state): bool => $state >= 4,
                    ])
                    ->formatStateUsing(fn (int $state): string => str_repeat('⭐', $state)." ({$state}/5)"),

                TextColumn::make('comment')
                    ->label('Nội dung')
                    ->limit(60)
                    ->searchable()
                    ->placeholder('(Không có nhận xét)'),

                BadgeColumn::make('status')
                    ->label('Trạng thái')
                    ->colors([
                        'success' => 'published',
                        'danger' => 'hidden',
                        'gray' => 'deleted',
                        'secondary' => fn (?string $state): bool => ! in_array($state, ['published', 'hidden', 'deleted']),
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'published' => 'Hiển thị',
                        'hidden' => 'Đã ẩn',
                        'deleted' => 'Đã gỡ',
                        default => $state,
                    }),

                BadgeColumn::make('deleted_at')
                    ->label('Vi phạm')
                    ->colors(['danger' => fn ($state): bool => $state !== null])
                    ->formatStateUsing(fn ($state): string => $state !== null ? 'Đã xóa' : 'Bình thường'),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->paginated([5, 10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'published' => 'Hiển thị',
                        'hidden' => 'Đã ẩn',
                        'deleted' => 'Đã gỡ',
                    ]),

                SelectFilter::make('rating')
                    ->label('Số sao')
                    ->options([
                        1 => '1 sao',
                        2 => '2 sao',
                        3 => '3 sao',
                        4 => '4 sao',
                        5 => '5 sao',
                    ]),
            ])
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Xem'),

                    Action::make('delete_review')
                        ->label('Xóa vi phạm')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Xóa Review vi phạm')
                        ->modalDescription('Review sẽ bị ẩn khỏi hiển thị công khai. Hành động này không thể hoàn tác.')
                        ->modalSubmitActionLabel('Xóa')
                        ->visible(fn (Review $record): bool => $record->deleted_at === null)
                        ->action(function (Review $record): void {
                            $record->update([
                                'status' => 'deleted',
                                'deleted_at' => now(),
                            ]);
                            Notification::make()
                                ->title('Đã xóa review vi phạm thành công.')
                                ->success()
                                ->send();
                        }),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
