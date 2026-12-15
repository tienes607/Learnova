<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\EnrollmentStats;
use App\Filament\Support\EnrollmentCourseMetrics;
use App\Models\Course;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentCoursesTableWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 8;

    public static function canView(): bool
    {
        return EnrollmentManagement::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canView(), 403);
    }

    public function updatedPageFilters(): void
    {
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Chi tiết ghi danh theo khóa học')
            ->query(fn (): Builder => EnrollmentCourseMetrics::query($this->pageFilters))
            ->columns([
                TextColumn::make('title')
                    ->label('Khóa học')
                    ->wrap()
                    ->searchable(['title', 'slug'])
                    ->sortable(),
                TextColumn::make('instructor.name')
                    ->label('Giảng viên')
                    ->wrap()
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('enrollments_count')
                    ->label('Lượt ghi danh trong kỳ')
                    ->numeric(decimalPlaces: 0, thousandsSeparator: '.')
                    ->alignEnd()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('enrollment_totals.enrollments_count', $direction)),
            ])
            ->recordActions([
                Action::make('progress')
                    ->label('Tiến độ toàn khóa')
                    ->visible(EnrollmentStats::canAccess())
                    ->url(fn (Course $record): string => EnrollmentStats::getUrl([
                        'filters' => ['course' => ['value' => $record->id]],
                    ])),
            ])
            ->searchPlaceholder('Tìm theo khóa học hoặc giảng viên')
            ->defaultSort('enrollments_count', 'desc')
            ->emptyStateHeading('Chưa có khóa học nào có lượt ghi danh trong kỳ')
            ->paginationMode(PaginationMode::Default)
            ->paginationPageOptions([5, 10, 25])
            ->defaultPaginationPageOption(10);
    }
}
