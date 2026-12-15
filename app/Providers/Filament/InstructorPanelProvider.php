<?php

namespace App\Providers\Filament;

use App\Filament\Instructor\Pages\InstructorCashFlowHistory;
use App\Filament\Instructor\Pages\InstructorRevenueOverview;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RedirectInstructorOverviewToCourses;
use App\Models\Course;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class InstructorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('instructor')
            ->path('instructor')
            ->spa(hasPrefetching: true)
            ->spaUrlExceptions(fn (): array => [route('instructor.courses.index')])
            ->unsavedChangesAlerts()
            ->brandName('Learnova')
            ->homeUrl(fn (): string => config('course-basic.enabled') === true && auth()->user()?->can('viewAnyAsInstructor', Course::class)
                ? route('instructor.courses.index')
                : InstructorRevenueOverview::getUrl())
            ->login(fn (): RedirectResponse => to_route('login'))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                'Tài chính',
            ])
            ->navigationItems([
                NavigationItem::make('Khóa học của tôi')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->visible(fn (): bool => config('course-basic.enabled') === true && auth()->user()?->can('viewAnyAsInstructor', Course::class))
                    ->url(fn (): string => route('instructor.courses.index')),
            ])
            ->pages([
                InstructorRevenueOverview::class,
                InstructorCashFlowHistory::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Instructor/Widgets'), for: 'App\\Filament\\Instructor\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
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
                RedirectInstructorOverviewToCourses::class,
            ]);
    }
}
