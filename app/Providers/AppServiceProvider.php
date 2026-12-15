<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\EnrollmentPolicy;
use Filament\Actions\Action;
use Filament\Actions\View\ActionsRenderHook;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::define('export-dashboard-report', fn (User $user): bool => $user->hasPermission('reports.export'));
        Gate::define('learn', [EnrollmentPolicy::class, 'learn']);

        Action::configureUsing(fn (Action $action): Action => $action->unsavedChangesAlert(false));
        FilamentView::registerRenderHook(
            ActionsRenderHook::MODAL_SCHEMA_BEFORE,
            fn (array $data): View => view('filament.components.unsaved-action-changes', $data),
        );
        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): View => view('filament.components.discard-changes-modal'),
        );

        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');
            $identity = is_string($email) ? mb_strtolower(trim($email)) : '';

            return Limit::perMinute((int) config('auth.login_attempts_per_minute', 5))
                ->by(hash('sha256', $identity.'|'.$request->ip()))
                ->response(fn (Request $request, array $headers): Response => response()->view('auth.login', [
                    'throttleMessage' => 'Bạn đã thử đăng nhập quá nhiều lần. Vui lòng đợi một phút rồi thử lại.',
                ], 429, $headers));
        });
    }
}
