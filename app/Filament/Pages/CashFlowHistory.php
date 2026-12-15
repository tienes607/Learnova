<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasTableWidthToggle;

class CashFlowHistory extends CashFlowHistoryPage
{
    use HasTableWidthToggle;

    protected static string $routePath = '/finance/cash-flow';

    protected static ?string $slug = 'finance/cash-flow';

    protected static string $historyRole = 'admin';

    protected static ?int $navigationSort = 4;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }
}
