<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueStats;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use Filament\Tables\Columns\TextColumn;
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
            ->description('Xếp theo tổng thanh toán đã xác minh, trước điều chỉnh.')
            ->query(fn (): Builder => app(RevenueReportMetrics::class)
                ->topCourses(...RevenueReportDateRange::fromFilters($this->pageFilters ?? [])))
            ->columns([
                TextColumn::make('title')->label('Khóa học')->wrap(),
                TextColumn::make('payment_count')->label('Giao dịch')->numeric(locale: 'vi')->alignEnd(),
                TextColumn::make('payment_total')->label('Thanh toán')->money('VND', locale: 'vi')->alignEnd(),
            ])
            ->emptyStateHeading('Chưa có giao dịch đã xác minh trong kỳ')
            ->paginated(false);
    }
}
