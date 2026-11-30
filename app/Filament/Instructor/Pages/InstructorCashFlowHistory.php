<?php

namespace App\Filament\Instructor\Pages;

use App\Filament\Instructor\Widgets\InstructorFinancialAdjustmentsTableWidget;
use App\Filament\Instructor\Widgets\InstructorPayoutsTableWidget;
use App\Filament\Instructor\Widgets\InstructorRevenueAllocationsTableWidget;
use App\Models\Course;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class InstructorCashFlowHistory extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/finance/history';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?string $navigationLabel = 'Lịch sử doanh thu & chi trả';

    protected static ?string $title = 'Lịch sử doanh thu & chi trả';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->role === 'instructor' && $user->isActive();
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Lọc dữ liệu')
                ->schema([
                    DatePicker::make('startDate')
                        ->label('Từ ngày')
                        ->maxDate(fn (Get $get): mixed => $get('endDate') ?: now())
                        ->live(),
                    DatePicker::make('endDate')
                        ->label('Đến ngày')
                        ->minDate(fn (Get $get): mixed => $get('startDate') ?: null)
                        ->maxDate(now())
                        ->live(),
                    Select::make('courseId')
                        ->label('Khóa học')
                        ->placeholder('Tất cả khóa học')
                        ->options(fn (): array => Course::withTrashed()
                            ->where('instructor_id', auth()->id())
                            ->orderBy('title')
                            ->pluck('title', 'id')
                            ->all())
                        ->searchable()
                        ->live(),
                ])
                ->columns([
                    'md' => 2,
                    'xl' => 3,
                ])
                ->footerActions([
                    Action::make('clearFilters')
                        ->label('Xóa bộ lọc')
                        ->color('gray')
                        ->size('sm')
                        ->disabled(fn (): bool => ! filled($this->filters['startDate'] ?? null)
                            && ! filled($this->filters['endDate'] ?? null)
                            && ! filled($this->filters['courseId'] ?? null))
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

    public function getSubheading(): string|Htmlable|null
    {
        return 'Các khoản phân chia, điều chỉnh và chi trả thuộc tài khoản của bạn.';
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            InstructorRevenueAllocationsTableWidget::class,
            InstructorFinancialAdjustmentsTableWidget::class,
            InstructorPayoutsTableWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
