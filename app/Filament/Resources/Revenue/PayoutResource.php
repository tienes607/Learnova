<?php

namespace App\Filament\Resources\Revenue;

use App\Filament\Resources\Revenue\Pages\ListPayouts;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Resources\Revenue\Tables\PayoutsTable;
use App\Models\Payout;
use App\Services\AdminDashboardNavigationMetrics;
use App\Services\InstructorRevenueSummary;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PayoutResource extends Resource
{
    protected static ?string $model = Payout::class;

    protected static ?string $recordTitleAttribute = 'payout_number';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $navigationLabel = 'Lịch sử chi trả giảng viên';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Chi trả';

    protected static ?string $pluralModelLabel = 'Lịch sử Chi trả';

    public static function getNavigationBadge(): ?string
    {
        return app(AdminDashboardNavigationMetrics::class)->navigationBadge(
            auth()->id(), 'payout', app(InstructorRevenueSummary::class)->environment(),
        );
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'notification';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return PayoutsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayouts::route('/'),
            'view' => ViewPayout::route('/{record}'),
        ];
    }
}
