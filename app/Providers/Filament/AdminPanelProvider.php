<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\CashFlowHistory;
use App\Filament\Pages\CourseStats;
use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\InstructorQuality;
use App\Filament\Pages\MomoPayments;
use App\Filament\Pages\RevenueStats;
use App\Filament\Pages\ReviewStats;
use App\Filament\Pages\SystemAuditLog;
use App\Filament\Pages\SystemStats;
use App\Filament\Pages\UserStats;
use App\Filament\Resources\Courses\CourseResource;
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
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

use function Filament\Support\original_request;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Learnova')
            ->login(Login::class)
            ->topbar(false)
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->colors([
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
                    ->url(fn (): string => AdminDashboard::getUrl()),
                NavigationItem::make('Thống kê hệ thống')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedChartBarSquare)
                    ->sort(1)
                    ->url(fn (): string => SystemStats::getUrl()),
                NavigationItem::make('Thống kê doanh thu')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->sort(2)
                    ->url(fn (): string => RevenueStats::getUrl()),
                NavigationItem::make('Thống kê người dùng')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedUsers)
                    ->sort(3)
                    ->url(fn (): string => UserStats::getUrl()),
                NavigationItem::make('Thống kê khóa học')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->sort(4)
                    ->url(fn (): string => CourseStats::getUrl()),
                NavigationItem::make('Thống kê ghi danh')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->sort(5)
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.pages.enrollment-management'))
                    ->url(fn (): string => EnrollmentManagement::getUrl()),
                NavigationItem::make('Thống kê đánh giá')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedStar)
                    ->sort(6)
                    ->url(fn (): string => ReviewStats::getUrl()),
                NavigationItem::make('Đánh giá giảng viên')
                    ->group('Thống kê & Báo cáo')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->sort(7)
                    ->url(fn (): string => InstructorQuality::getUrl()),
                NavigationItem::make('Chờ duyệt')
                    ->group('Khóa học')
                    ->icon(Heroicon::OutlinedClock)
                    ->sort(2)
                    ->badge(function (): ?string {
                        $count = CourseResource::getPendingSubmissionCount();

                        return $count > 0 ? (string) $count : null;
                    }, color: 'warning')
                    ->isActiveWhen(fn (): bool => original_request()->routeIs('filament.admin.resources.courses.index')
                        && original_request()->query('tab') === 'pending')
                    ->url(fn (): string => CourseResource::getUrl('index', ['tab' => 'pending'])),
                NavigationItem::make('Thanh toán MoMo')
                    ->group('Bán hàng')
                    ->icon(Heroicon::OutlinedCreditCard)
                    ->sort(2)
                    ->url(fn (): string => MomoPayments::getUrl()),
                NavigationItem::make('Lịch sử doanh thu & chi trả')
                    ->group('Tài chính')
                    ->icon(Heroicon::OutlinedArrowTrendingUp)
                    ->sort(4)
                    ->url(fn (): string => CashFlowHistory::getUrl()),
                NavigationItem::make('Nhật ký hoạt động')
                    ->group('Hệ thống')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->sort(1)
                    ->url(fn (): string => SystemAuditLog::getUrl()),
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => filament()->auth()->check()
                    ? view('filament.components.topbar-alerts', [
                        'counts' => app(AdminDashboardNavigationMetrics::class)->getCounts(),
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
