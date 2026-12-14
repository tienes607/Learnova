<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AdminKpiOverview;
use App\Filament\Widgets\AlertsGovernanceWidget;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\PopularCoursesChartWidget;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\Category;
use App\Services\AdminDashboardMetrics;
use App\Services\CreateAdminAnnouncement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\Gate;

/**
 * FR-67 — Admin Dashboard (Tổng quan Quản trị & Vận hành)
 *
 * Trang tổng quan hiển thị các chỉ số vận hành chính của toàn hệ thống.
 * Chỉ dành cho Quản trị viên.
 */
class AdminDashboard extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/admin-dashboard';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Tổng quan Quản trị & Vận hành';

    protected ?string $subheading = 'Báo cáo tổng hợp số liệu vận hành đào tạo, doanh thu học phí, kiểm soát chất lượng giảng dạy và cảnh báo rủi ro toàn hệ thống.';

    protected static ?int $navigationSort = -1;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('panel.admin') ?? false;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        DatePicker::make('startDate')
                            ->label('Từ ngày')
                            ->maxDate(fn (Get $get): mixed => $get('endDate') ?: now()),
                        DatePicker::make('endDate')
                            ->label('Đến ngày')
                            ->minDate(fn (Get $get): mixed => $get('startDate') ?: null)
                            ->maxDate(now()),
                        Select::make('orderStatus')
                            ->label('Trạng thái đơn hàng')
                            ->placeholder('Chọn trạng thái')
                            ->options(AdminDashboardMetrics::ORDER_STATUSES),
                        Select::make('categoryId')
                            ->label('Danh mục khóa học')
                            ->placeholder('Chọn danh mục')
                            ->options(fn (): array => Category::query()
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable(),
                    ])
                    ->columns([
                        'md' => 2,
                        'xl' => 4,
                    ])
                    ->footerActions([
                        Action::make('clearFilters')
                            ->label('Xóa bộ lọc')
                            ->icon(Heroicon::OutlinedXMark)
                            ->color('gray')
                            ->size('sm')
                            ->disabled(fn (): bool => collect($this->filters ?? [])->filter(fn (mixed $value): bool => filled($value))->isEmpty())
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

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('exportExcel')
                    ->label('Tải Excel (.xlsx)')
                    ->url(fn (): string => $this->reportUrl('xlsx')),
                Action::make('printReport')
                    ->label('In / Lưu PDF')
                    ->url(fn (): string => $this->reportUrl('print'))
                    ->openUrlInNewTab(),
            ])
                ->button()
                ->visible(fn (): bool => Gate::allows('export-dashboard-report'))
                ->label('Xuất báo cáo tổng hợp (PDF/Excel)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray'),

            Action::make('createAnnouncement')
                ->label('Tạo thông báo toàn sàn')
                ->icon(Heroicon::OutlinedMegaphone)
                ->color('primary')
                ->modalHeading('Tạo thông báo toàn sàn')
                ->modalDescription('Gửi thông báo vận hành tới toàn bộ người dùng và ghi nhận vào nhật ký hệ thống.')
                ->form([
                    TextInput::make('title')
                        ->label('Tiêu đề thông báo')
                        ->required()
                        ->maxLength(150),
                    Textarea::make('message')
                        ->label('Nội dung chi tiết')
                        ->required()
                        ->rows(3)
                        ->maxLength(500),
                ])
                ->action(function (array $data, CreateAdminAnnouncement $createAdminAnnouncement): void {
                    $createAdminAnnouncement->handle(
                        auth()->user(),
                        $data['title'],
                        $data['message'],
                    );

                    Notification::make()
                        ->title('Đã phát thông báo toàn sàn.')
                        ->success()
                        ->send();
                }),
        ];
    }

    private function reportUrl(string $format): string
    {
        return route('filament.admin.dashboard.report', ['format' => $format] + ($this->filters ?? []));
    }

    /** @return array<class-string<Widget>|WidgetConfiguration> */
    public function getWidgets(): array
    {
        $enrollmentReportUrl = EnrollmentManagement::canAccess() ? EnrollmentManagement::getUrl() : null;

        return [
            AdminKpiOverview::class,
            RevenueChartWidget::make(['reportUrl' => RevenueStats::canAccess() ? RevenueStats::getUrl() : null]),
            EnrollmentChartWidget::make(['reportUrl' => $enrollmentReportUrl]),
            CategoryDistributionWidget::make(['reportUrl' => $enrollmentReportUrl]),
            PopularCoursesChartWidget::make(['reportUrl' => $enrollmentReportUrl]),
            RecentOrdersWidget::class,
            AlertsWidget::class,
            AlertsGovernanceWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
