<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AdminKpiOverview;
use App\Filament\Widgets\AlertsGovernanceWidget;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Services\CreateAdminAnnouncement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

/**
 * FR-67 — Admin Dashboard (Tổng quan Quản trị & Vận hành)
 *
 * Trang tổng quan hiển thị các chỉ số vận hành chính của toàn hệ thống.
 * Chỉ dành cho Quản trị viên.
 */
class AdminDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Tổng quan Quản trị & Vận hành';

    protected ?string $subheading = 'Báo cáo tổng hợp số liệu vận hành đào tạo, doanh thu học phí, kiểm soát chất lượng giảng dạy và cảnh báo rủi ro toàn hệ thống.';

    protected static ?int $navigationSort = -1;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected string $view = 'filament.pages.admin-dashboard';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->role === 'admin';
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportReport')
                ->label('Xuất báo cáo tổng hợp (PDF/Excel)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(route('filament.admin.pages.admin-dashboard')),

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

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            AdminKpiOverview::class,
            RevenueChartWidget::class,
            EnrollmentChartWidget::class,
            CategoryDistributionWidget::class,
            RecentOrdersWidget::class,
            AlertsWidget::class,
            AlertsGovernanceWidget::class,
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
