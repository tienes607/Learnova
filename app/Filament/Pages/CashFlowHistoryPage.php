<?php

namespace App\Filament\Pages;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Filament\Widgets\FinancialAdjustmentsHistoryTableWidget;
use App\Filament\Widgets\PayoutHistoryTableWidget;
use App\Filament\Widgets\RevenueAllocationsHistoryTableWidget;
use App\Models\Course;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

abstract class CashFlowHistoryPage extends Dashboard
{
    use HasFiltersForm;

    protected static string $historyRole;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?string $title = 'Lịch sử doanh thu & chi trả';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->role === static::$historyRole
            && $user->hasPermission(static::$historyRole === 'admin' ? 'payouts.manage' : 'payouts.view-own');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Lọc dữ liệu')
                ->description('Lọc theo ngày ghi nhận doanh thu, ngày hiệu lực điều chỉnh và ngày tạo lệnh chi trả.')
                ->schema([
                    DatePicker::make('startDate')
                        ->label('Từ ngày')
                        ->maxDate(fn (Get $get) => CashFlowHistoryFilters::date($get('endDate')) ?? now(CashFlowHistoryFilters::TIMEZONE)),
                    DatePicker::make('endDate')
                        ->label('Đến ngày')
                        ->minDate(fn (Get $get) => CashFlowHistoryFilters::date($get('startDate')))
                        ->maxDate(now(CashFlowHistoryFilters::TIMEZONE)),
                    Select::make('courseId')
                        ->label('Khóa học')
                        ->placeholder('Tất cả khóa học')
                        ->searchable()
                        ->searchPrompt('Nhập tên khóa học')
                        ->getSearchResultsUsing(fn (string $search): array => $this->historyCourses()
                            ->whereLike('title', '%'.$search.'%')
                            ->orderBy('title')
                            ->limit(50)
                            ->pluck('title', 'id')
                            ->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => $this->historyCourses()
                            ->whereKey(CashFlowHistoryFilters::courseId($value))
                            ->value('title')),
                ])
                ->columns(['md' => 2, 'xl' => 3])
                ->footerActions([
                    Action::make('clearFilters')
                        ->label('Xóa bộ lọc')
                        ->color('gray')
                        ->size('sm')
                        ->disabled(fn (): bool => ! array_filter($this->filters ?? []))
                        ->action(fn () => $this->clearFilters()),
                ])
                ->footerActionsAlignment(Alignment::End)
                ->columnSpanFull(),
        ]);
    }

    public function clearFilters(): void
    {
        $this->filters = null;

        if ($this->persistsFiltersInSession()) {
            session()->forget($this->getFiltersSessionKey());
        }

        $this->getFiltersForm()->fill();
    }

    /** @return array<class-string<Widget>> */
    public function getWidgets(): array
    {
        return [
            RevenueAllocationsHistoryTableWidget::class,
            FinancialAdjustmentsHistoryTableWidget::class,
            PayoutHistoryTableWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function normalizeTableFilterValuesFromQueryString(array &$data): void
    {
        $data = [
            'startDate' => CashFlowHistoryFilters::date($data['startDate'] ?? null)?->toDateString(),
            'endDate' => CashFlowHistoryFilters::date($data['endDate'] ?? null)?->toDateString(),
            'courseId' => CashFlowHistoryFilters::courseId($data['courseId'] ?? null),
        ];
    }

    /** @return Builder<Course> */
    private function historyCourses(): Builder
    {
        abort_unless(static::canAccess(), 403);

        $instructorId = auth()->id();

        return Course::withTrashed()
            ->when(static::$historyRole === 'instructor', fn (Builder $courses): Builder => $courses
                ->where(fn (Builder $ownedCourses): Builder => $ownedCourses
                    ->where('instructor_id', $instructorId)
                    ->orWhereHas('orders.payments.allocation', fn (Builder $allocations): Builder => $allocations
                        ->where('instructor_id', $instructorId))));
    }
}
