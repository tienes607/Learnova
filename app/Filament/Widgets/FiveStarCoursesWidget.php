<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\ReviewReportFilters;
use App\Models\Course;
use App\Services\ReviewStatsMetrics;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class FiveStarCoursesWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 8;

    public function updatedPageFilters(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Khóa học có nhiều đánh giá 5 sao nhất')
            ->emptyStateHeading('Chưa có khóa học nào có đánh giá 5 sao trong phạm vi này.')
            ->query(fn (): Builder => app(ReviewStatsMetrics::class)
                ->fiveStarCourses(...ReviewReportFilters::fromFilters($this->pageFilters)))
            ->columns([
                TextColumn::make('title')->label('Khóa học')->color('primary')->wrap(),
                TextColumn::make('five_star_count')->label('Lượt đánh giá 5 sao')->alignEnd()
                    ->formatStateUsing(fn (int|string $state): string => number_format((int) $state, 0, ',', '.')),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('five_star_count')->orderBy('courses.id'))
            ->queryStringIdentifier('fiveStarCourses')
            ->paginated([10])
            ->recordUrl(fn (Course $record): string => ReviewResource::getUrl('course-five-star-reviews', [
                'course' => $record->getKey(),
                'reviewFilters' => array_filter($this->pageFilters ?? []),
            ]));
    }
}
