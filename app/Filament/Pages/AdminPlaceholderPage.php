<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

abstract class AdminPlaceholderPage extends Page
{
    protected string $view = 'filament.pages.admin-placeholder';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('panel.admin') ?? false;
    }
}
