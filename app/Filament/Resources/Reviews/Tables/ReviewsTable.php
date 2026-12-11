<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Filament\Resources\Reviews\Pages\ListCourseFiveStarReviews;
use App\Filament\Resources\Reviews\Pages\ListCourseRatedReviews;
use App\Models\Review;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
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
                    ->label('Số sao')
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
                SelectFilter::make('instructor')
                    ->label('Giảng viên')
                    ->placeholder('Tất cả giảng viên')
                    ->options(fn (): array => User::query()->where('role', 'instructor')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, int|string $instructorId): Builder => $query->whereHas('enrollment.course', fn (Builder $course): Builder => $course
                            ->withTrashed()
                            ->where('instructor_id', $instructorId)),
                    ))
                    ->hiddenOn(ListCourseRatedReviews::class),

                SelectFilter::make('course')
                    ->label('Khóa học')
                    ->placeholder('Tất cả khóa học')
                    ->relationship('enrollment.course', 'title', fn (Builder $query): Builder => $query->withTrashed())
                    ->searchable()
                    ->preload()
                    ->hiddenOn(ListCourseRatedReviews::class),

                SelectFilter::make('rating')
                    ->label('Số sao')
                    ->placeholder('Tất cả số sao')
                    ->options([
                        1 => '1 sao',
                        2 => '2 sao',
                        3 => '3 sao',
                        4 => '4 sao',
                        5 => '5 sao',
                    ])
                    ->hiddenOn(ListCourseFiveStarReviews::class),

                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->placeholder('Tất cả trạng thái')
                    ->options([
                        'published' => 'Hiển thị',
                        'hidden' => 'Đã ẩn',
                        'deleted' => 'Đã gỡ',
                    ]),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['md' => 2, 'xl' => 4])
            ->deferFilters(false)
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
                            Gate::authorize('delete', $record);
                            $record->removeForViolation();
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
