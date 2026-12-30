<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueStats;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use App\Models\Course;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class TopRevenueCoursesWidget extends TableWidget
{
    use HandlesTableLoadFailures;
    use InteractsWithPageFilters;

    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return RevenueStats::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canView(), 403);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Top 10 khóa học theo doanh thu')
            ->description('Xếp theo thanh toán đã xác minh trong kỳ. Điểm trung bình dựa trên tất cả đánh giá đang công khai.')
            ->query(fn (): Builder => app(RevenueReportMetrics::class)
                ->topCourses(...RevenueReportDateRange::fromFilters($this->pageFilters ?? [])))
            ->columns([
                TextColumn::make('title')->label('Khóa học')->wrap(),
                TextColumn::make('payment_count')->label('Giao dịch')->numeric(locale: 'vi')->alignEnd(),
                TextColumn::make('payment_total')->label('Thanh toán')->money('VND', locale: 'vi')->alignEnd(),
                TextColumn::make('average_rating')->label('Đánh giá')->badge()->placeholder('Chưa có')
                    ->formatStateUsing(fn (Course $record): string => number_format($record->average_rating, 2, ',', '.').' ★ · '.$record->review_count.' lượt')
                    ->color(fn (Course $record): string => $record->average_rating < 3 ? 'danger' : 'gray'),
            ])
            ->filters([
                Filter::make('low_rating')->label('Top 10 có điểm dưới 3 sao')
                    ->query(fn (Builder $query): Builder => $query->where('ratings.average_rating', '<', 3)),
            ])
            ->emptyStateHeading(fn (): string => ($this->getTableFilterState('low_rating')['isActive'] ?? false)
                ? 'Không có khóa học nào trong Top 10 dưới 3 sao' : 'Chưa có giao dịch đã xác minh trong kỳ')
            ->paginated(false);
    }
}
