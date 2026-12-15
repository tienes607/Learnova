<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\CashFlowHistory;
use App\Filament\Pages\CourseStats;
use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\InstructorQuality;
use App\Filament\Pages\RevenueStats;
use App\Filament\Pages\ReviewStats;
use App\Filament\Pages\SystemStats;
use App\Filament\Pages\UserStats;
use App\Filament\Resources\Courses\CourseResource;
use App\Http\Controllers\AdminDashboardReportController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Services\AdminDashboardNavigationMetrics;
use Filament\Enums\GlobalSearchPosition;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

use function Filament\Support\original_request;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $retryAdvice = 'Kiểm tra kết nối mạng và tải lại trang để xem kết quả trước khi thử lại.';

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->spa(hasPrefetching: true)
            ->registerErrorNotification('Không thể xác nhận kết quả thao tác.', $retryAdvice)
            ->registerErrorNotification(
                'Bạn không có quyền thực hiện thao tác này.',
                'Vui lòng tải lại trang để cập nhật quyền truy cập.',
                statusCode: 403,
            )
            ->registerErrorNotification('Yêu cầu quá thời gian phản hồi.', $retryAdvice, statusCode: 408)
            ->registerErrorNotification('Yêu cầu quá thời gian phản hồi.', $retryAdvice, statusCode: 504)
            ->unsavedChangesAlerts()
            ->spaUrlExceptions(['*/admin/admin-dashboard/report/*'])
            ->authenticatedRoutes(function (): void {
                Route::get('admin-dashboard/report/{format}', AdminDashboardReportController::class)
                    ->whereIn('format', ['print', 'xlsx'])
                    ->name('dashboard.report');
            })
            ->brandName('Learnova')
            ->login(fn (): RedirectResponse => to_route('login'))
            ->topbar(false)
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->colors([
                'notification' => Color::Orange,
                'primary' => Color::Amber,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                'Thống kê & Báo cáo',
                'Người dùng',
                'Khóa học',
                'Bán hàng',
                'Kiểm duyệt đánh giá',
                'Tài chính',
                'Hệ thống',
            ])
            ->navigationItems([
                NavigationItem::make('Dashboard')
                    ->icon(Heroicon::OutlinedSquares2x2)
                    ->sort(-1)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(AdminDashboard::getRouteName()))
                    ->url(fn (): string => AdminDashboard::getUrl()),
                NavigationItem::make('Thống kê hệ thống')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedChartBarSquare)
                    ->sort(1)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(SystemStats::getRouteName()))
                    ->url(fn (): string => SystemStats::getUrl()),
                NavigationItem::make('Thống kê doanh thu')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->sort(2)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(RevenueStats::getRouteName()))
                    ->url(fn (): string => RevenueStats::getUrl()),
                NavigationItem::make('Thống kê người dùng')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedUsers)
                    ->sort(3)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(UserStats::getRouteName()))
                    ->url(fn (): string => UserStats::getUrl()),
                NavigationItem::make('Thống kê khóa học')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->sort(4)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(CourseStats::getRouteName()))
                    ->url(fn (): string => CourseStats::getUrl()),
                NavigationItem::make('Thống kê ghi danh')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->sort(5)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(EnrollmentManagement::getRouteName()))
                    ->url(fn (): string => EnrollmentManagement::getUrl()),
                NavigationItem::make('Thống kê đánh giá')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedStar)
                    ->sort(6)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(ReviewStats::getRouteName()))
                    ->url(fn (): string => ReviewStats::getUrl()),
                NavigationItem::make('Đánh giá giảng viên')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->sort(7)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(InstructorQuality::getRouteName()))
                    ->url(fn (): string => InstructorQuality::getUrl()),
                NavigationItem::make('Chờ duyệt')
                    ->group('Khóa học')
                    ->icon(Heroicon::OutlinedClock)
                    ->sort(2)
                    ->badge(fn (): ?string => app(AdminDashboardNavigationMetrics::class)->navigationBadge(auth()->id(), 'course'), color: 'notification')
                    ->isActiveWhen(fn (): bool => original_request()->routeIs('filament.admin.resources.courses.index')
                        && original_request()->query('tab') === 'pending')
                    ->url(fn (): string => CourseResource::getUrl('index', ['tab' => 'pending'])),
                NavigationItem::make('Lịch sử doanh thu & chi trả')
                    ->group('Tài chính')
                    ->icon(Heroicon::OutlinedArrowTrendingUp)
                    ->sort(4)
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(CashFlowHistory::getRouteName()))
                    ->url(fn (): string => CashFlowHistory::getUrl()),
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => filament()->auth()->check()
                    ? view('filament.components.topbar-alerts', [
                        'unreadCount' => array_sum(app(AdminDashboardNavigationMetrics::class)->unreadCounts(auth()->id())),
                    ])->render()
                    : '',
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                AdminDashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                EnsureUserIsActive::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
