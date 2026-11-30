<?php

namespace App\Filament\Instructor\Pages;

use App\Filament\Instructor\Widgets\InstructorRevenueSummaryWidget;
use App\Models\User;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

class InstructorRevenueOverview extends Dashboard
{
    protected static string $routePath = '/';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Số dư & doanh thu';

    protected static ?string $title = 'Số dư & doanh thu';

    protected ?string $subheading = 'Theo dõi khoản doanh thu được chia, số tiền đã chi trả và số dư đủ điều kiện chi trả.';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->role === 'instructor' && $user->isActive();
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [InstructorRevenueSummaryWidget::class];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
