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

class CategoryRevenueWidget extends TableWidget
{
    use HandlesTableLoadFailures;
    use InteractsWithPageFilters;

    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        return RevenueStats::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canView(), 403);
    }

    public function updatedPageFilters(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Doanh thu theo danh mục')
            ->description('Tổng thanh toán trước điều chỉnh, theo danh mục của phiên bản đã mua.')
            ->query(fn (): Builder => app(RevenueReportMetrics::class)
                ->categoryRevenue(...RevenueReportDateRange::fromFilters($this->pageFilters ?? [])))
            ->columns([
                TextColumn::make('name')->label('Danh mục')->wrap(),
                TextColumn::make('payment_count')->label('Giao dịch')->numeric(locale: 'vi')->alignEnd(),
                TextColumn::make('payment_total')->label('Thanh toán')->money('VND', locale: 'vi')->alignEnd(),
            ])
            ->emptyStateHeading('Chưa có giao dịch đã xác minh trong kỳ')
            ->paginated([10]);
    }
}
