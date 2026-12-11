<?php

namespace App\Providers;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\View\ActionsRenderHook;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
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
        Gate::define('export-dashboard-report', fn (User $user): bool => $user->hasPermission('reports.export'));

        Action::configureUsing(fn (Action $action): Action => $action->unsavedChangesAlert(false));
        FilamentView::registerRenderHook(
            ActionsRenderHook::MODAL_SCHEMA_BEFORE,
            fn (array $data): View => view('filament.components.unsaved-action-changes', $data),
        );
        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): View => view('filament.components.discard-changes-modal'),
        );
    }
}
