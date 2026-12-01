<?php

namespace App\Filament\Instructor\Pages;

use App\Filament\Pages\CashFlowHistoryPage;

class InstructorCashFlowHistory extends CashFlowHistoryPage
{
    protected static string $routePath = '/finance/history';

    protected static string $historyRole = 'instructor';

    protected static ?int $navigationSort = 2;
}
