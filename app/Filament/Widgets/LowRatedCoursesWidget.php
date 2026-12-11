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

class LowRatedCoursesWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 9;

    public function updatedPageFilters(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Khóa học có nhiều đánh giá 1–2 sao nhất')
            ->emptyStateHeading('Chưa có khóa học nào có đánh giá 1–2 sao trong phạm vi này.')
            ->query(fn (): Builder => app(ReviewStatsMetrics::class)
                ->lowRatedCourses(...ReviewReportFilters::fromFilters($this->pageFilters)))
            ->columns([
                TextColumn::make('title')->label('Khóa học')->color('primary')->wrap(),
                TextColumn::make('low_rating_count')->label('Lượt đánh giá 1–2 sao')->alignEnd()
                    ->formatStateUsing(fn (int|string $state): string => number_format((int) $state, 0, ',', '.')),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('low_rating_count')->orderBy('courses.id'))
            ->paginated([10])
            ->recordUrl(fn (Course $record): string => ReviewResource::getUrl('course-low-ratings', [
                'course' => $record->getKey(),
                'reviewFilters' => array_filter($this->pageFilters ?? []),
            ]));
    }
}
