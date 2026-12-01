<?php

namespace App\Filament\Resources\ReviewReports\Tables;

use App\Filament\Support\ReviewReportActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReviewReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->columns([
                TextColumn::make('id')
                    ->label('Mã báo cáo')
                    ->sortable(),

                TextColumn::make('review_id')
                    ->label('Mã đánh giá')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->copyable(),

                TextColumn::make('review.enrollment.course.title')
                    ->label('Khóa học')
                    ->wrap(),

                TextColumn::make('review.rating')
                    ->label('Số sao')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => $state.' sao'),

                TextColumn::make('review.comment')
                    ->label('Đánh giá bị báo cáo')
                    ->placeholder('(Không có nhận xét)')
                    ->searchable()
                    ->limit(60)
                    ->wrap(),

                TextColumn::make('reporter.name')
                    ->label('Người báo cáo')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('reason')
                    ->label('Lý do')
                    ->searchable()
                    ->wrap()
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
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('Chưa xử lý'),

                TextColumn::make('resolved_at')
                    ->label('Thời gian xử lý')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Chưa xử lý')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Ngày báo cáo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('course')
                    ->label('Khóa học')
                    ->placeholder('Tất cả khóa học')
                    ->relationship('review.enrollment.course', 'title', fn (Builder $query): Builder => $query->withTrashed())
                    ->searchable()
                    ->preload(),

                SelectFilter::make('rating')
                    ->label('Số sao')
                    ->placeholder('Tất cả số sao')
                    ->options([1 => '1 sao', 2 => '2 sao', 3 => '3 sao', 4 => '4 sao', 5 => '5 sao'])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereRelation('review', 'rating', $data['value']),
                    )),

                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->placeholder('Tất cả trạng thái')
                    ->options([
                        'pending' => 'Chờ xử lý',
                        'resolved' => 'Đã xử lý',
                        'dismissed' => 'Bỏ qua',
                    ]),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['md' => 3])
            ->deferFilters(false)
            ->emptyStateHeading('Không tìm thấy báo cáo vi phạm')
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Xem'),

                    ...ReviewReportActions::make(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
