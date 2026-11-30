<?php

namespace App\Filament\Pages;

use Filament\Support\Icons\Heroicon;
use UnitEnum;

class CashFlowHistory extends AdminPlaceholderPage
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?string $slug = 'finance/cash-flow';

    protected static ?string $navigationLabel = 'Lịch sử doanh thu & chi trả';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 4;
}
