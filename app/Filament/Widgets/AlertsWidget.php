<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ReviewReports\ReviewReportResource;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Models\ReviewReport;
use Carbon\Carbon;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;

/**
 * FR-67 — Cảnh báo cần xử lý gấp
 *
 * Hiển thị các báo cáo vi phạm tồn đọng cần thẩm định & xử lý ngay.
 * SLA < 4 giờ làm việc (theo Figma mockup).
 */
class AlertsWidget extends BaseWidget
{
    use HandlesTableLoadFailures;
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Cảnh báo cần xử lý gấp';

    protected static ?string $subheading = 'Các tác vụ tồn đọng cần thẩm định & xử lý (SLA < 4H)';

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    public function updatedPageFilters(): void
    {
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $categoryId = $this->pageFilters['categoryId'] ?? null;

        return $table
            ->query(
                ReviewReport::query()
                    ->where('status', 'pending')
                    ->with(['review.enrollment.learner:id,name', 'review.enrollment.course:id,title'])
                    ->when(filled($startDate), fn ($query) => $query->where('created_at', '>=', Carbon::parse((string) $startDate)->startOfDay()))
                    ->when(filled($endDate), fn ($query) => $query->where('created_at', '<=', Carbon::parse((string) $endDate)->endOfDay()))
                    ->when(filled($categoryId), fn ($query) => $query->whereHas(
                        'review.enrollment.course',
                        fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
                    ))
            )
            ->recordUrl(ReviewReportResource::canViewAny()
                ? fn (ReviewReport $record): string => ReviewReportResource::getUrl('view', ['record' => $record])
                : null)
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('Mã')
                    ->formatStateUsing(fn ($state): string => '#REP-'.str_pad((string) $state, 4, '0', STR_PAD_LEFT))
                    ->weight(FontWeight::Bold)
                    ->color('danger'),

                Tables\Columns\TextColumn::make('review.enrollment.course.title')
                    ->label('Khóa học')
                    ->limit(40)
                    ->weight(FontWeight::Medium)
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('reason')
                    ->label('Lý do báo cáo')
                    ->limit(60)
                    ->color('gray'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'resolved' => 'success',
                        'dismissed' => 'gray',
                        default => 'info',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Chờ xử lý',
                        'resolved' => 'Đã xử lý',
                        'dismissed' => 'Bỏ qua',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Thời gian')
                    ->dateTime('d/m/Y H:i')
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->queryStringIdentifier('alerts')
            ->paginationMode(PaginationMode::Default)
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Không có cảnh báo tồn đọng')
            ->emptyStateDescription('Hệ thống đang hoạt động bình thường.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
