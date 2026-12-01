<?php

namespace App\Filament\Resources\Revenue;

use App\Filament\Resources\Revenue\Pages\ListPayouts;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Resources\Revenue\Tables\PayoutsTable;
use App\Models\Payout;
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
        $count = static::getModel()::query()
            ->where('environment', app(InstructorRevenueSummary::class)->environment())
            ->whereIn('status', Payout::OPEN_STATUSES)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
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
