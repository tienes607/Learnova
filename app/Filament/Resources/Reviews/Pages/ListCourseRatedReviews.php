<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Filament\Pages\ReviewStats;
use App\Filament\Support\ReviewReportFilters;
use App\Models\Course;
use App\Services\ReviewStatsMetrics;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

abstract class ListCourseRatedReviews extends ListReviews
{
    /** @var list<int> */
    protected static array $ratings;

    #[Locked]
    public Course $selectedCourse;

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $reviewFilters = null;

    public function getTabs(): array
    {
        return [];
    }

    public function mount(?string $course = null): void
    {
        abort_unless(ReviewStats::canAccess(), 403);
        abort_unless($course !== null && ctype_digit($course), 404);

        $this->selectedCourse = Course::withTrashed()->findOrFail($course);

        parent::mount();
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modifyQueryUsing(fn (Builder $query): Builder => app(ReviewStatsMetrics::class)
            ->reviewsForCourse($query, $this->selectedCourse->getKey(), static::$ratings, ...ReviewReportFilters::fromFilters($this->reviewFilters)));
    }

    public function getSubheading(): string
    {
        [$start, $end] = ReviewReportFilters::fromFilters($this->reviewFilters);

        return implode(' · ', array_filter([
            $this->selectedCourse->title,
            $start ? 'Từ '.$start->format('d/m/Y') : null,
            $end ? 'Đến '.$end->format('d/m/Y') : null,
        ]));
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToReviewStats')
                ->label('Về thống kê đánh giá')
                ->color('gray')
                ->extraAttributes(['data-panel-back' => true])
                ->url(fn (): string => ReviewStats::getUrl(['filters' => $this->reviewFilters ?? []])),
        ];
    }
}
