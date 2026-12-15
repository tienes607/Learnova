<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Support\ReportDateRange;
use App\Models\User;
use App\Services\InstructorQualityReportMetrics;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use UnitEnum;

class InstructorQuality extends AdminPlaceholderPage implements HasTable
{
    use HasQuickReportPeriods, InteractsWithTable {
        InteractsWithTable::normalizeTableFilterValuesFromQueryString insteadof HasQuickReportPeriods;
        updatedFilters as protected persistReportFilters;
        paginateTableQuery as protected paginateRanking;
    }

    protected bool $rankingLoadFailed = false;

    protected string $view = 'filament.pages.instructor-quality';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $slug = 'reports/instructor-quality';

    protected static ?string $navigationLabel = 'Đánh giá giảng viên';

    protected static ?string $title = 'Đánh giá giảng viên';

    protected ?string $subheading = 'Điểm trung bình của mỗi giảng viên được tính từ các đánh giá công khai trên tất cả khóa học của họ.';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 7;

    public function mount(): void
    {
        $this->mountInteractsWithTable();
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            $this->reportFiltersSection(),
        ]);
    }

    public function updatedFilters(): void
    {
        $this->persistReportFilters();
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(InstructorQualityReportMetrics::class)
                ->getInstructorQualityQuery(ReportDateRange::fromFilters($this->filters)))
            ->heading('Bảng xếp hạng chất lượng giảng viên')
            ->searchPlaceholder('Tìm theo tên giảng viên')
            ->columns([
                TextColumn::make('name')
                    ->label('Giảng viên')
                    ->url(fn (User $record): string => ReviewResource::getUrl('index', [
                        'filters' => ['instructor' => ['value' => $record->getKey()]],
                    ]))
                    ->color('primary')
                    ->searchable(),

                TextColumn::make('average_rating')
                    ->label('Điểm trung bình')
                    ->placeholder('Chưa có đánh giá')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 1, ',', '.').' / 5')
                    ->color(fn (mixed $state): string => match (true) {
                        (float) $state >= 4 => 'success',
                        (float) $state >= 3 => 'warning',
                        default => 'danger',
                    })
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('instructor_quality_metrics.average_rating IS NULL')
                        ->orderBy('instructor_quality_metrics.average_rating', $direction)),

                TextColumn::make('review_count')
                    ->label('Số lượt đánh giá')
                    ->numeric()
                    ->sortable()
                    ->alignCenter(),
            ])
            ->filters([
                TernaryFilter::make('has_reviews')
                    ->label('Đánh giá công khai')
                    ->placeholder('Tất cả giảng viên')
                    ->trueLabel('Đã có đánh giá')
                    ->falseLabel('Chưa có đánh giá')
                    ->attribute('instructor_quality_metrics.average_rating')
                    ->nullable(),
            ])
            ->deferFilters(false)
            ->recordActions([
                Action::make('ratingDistribution')
                    ->label('Xem phân bố sao')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->visible(fn (User $record): bool => $record->review_count > 0)
                    ->modal()
                    ->modalHeading(fn (User $record): string => 'Đánh giá của '.$record->name)
                    ->modalContent(fn (User $record): View => view('filament.widgets.review-stats-distribution', [
                        'report' => app(InstructorQualityReportMetrics::class)
                            ->ratingDistribution($record, ReportDateRange::fromFilters($this->filters)),
                        'hasFilters' => filled($this->filters['startDate'] ?? null) || filled($this->filters['endDate'] ?? null),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Đóng'),
            ])
            ->defaultSort('average_rating', 'desc')
            ->striped()
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading(fn (): string => match (true) {
                $this->rankingLoadFailed => 'Không thể tải bảng xếp hạng',
                $this->hasSearchOrFilters() => 'Không tìm thấy giảng viên phù hợp',
                default => 'Chưa có giảng viên',
            })
            ->emptyStateDescription(fn (): string => match (true) {
                $this->rankingLoadFailed => 'Vui lòng tải lại trang để thử lại.',
                $this->hasSearchOrFilters() => 'Hãy thử tên khác hoặc xóa bộ lọc.',
                default => 'Báo cáo sẽ hiển thị khi hệ thống có giảng viên.',
            });
    }

    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        try {
            return $this->paginateRanking($query);
        } catch (QueryException $exception) {
            report($exception);
            $this->rankingLoadFailed = true;

            return new LengthAwarePaginator([], 0, (int) $this->getTableRecordsPerPage());
        }
    }

    private function hasSearchOrFilters(): bool
    {
        return filled($this->getTableSearch()) || $this->getTable()->getActiveFiltersCount() > 0;
    }
}
