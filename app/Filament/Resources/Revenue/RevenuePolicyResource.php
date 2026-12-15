<?php

namespace App\Filament\Resources\Revenue;

use App\Filament\Resources\Revenue\Pages\CreateRevenuePolicy;
use App\Filament\Resources\Revenue\Pages\ListRevenuePolicies;
use App\Filament\Resources\Revenue\Pages\ViewRevenuePolicy;
use App\Filament\Resources\Revenue\Schemas\RevenuePolicyForm;
use App\Filament\Resources\Revenue\Tables\RevenuePoliciesTable;
use App\Models\RevenuePolicy;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class RevenuePolicyResource extends Resource
{
    public const DISPLAY_TIMEZONE = 'Asia/Ho_Chi_Minh';

    protected static ?string $model = RevenuePolicy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Chính sách doanh thu';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'chính sách doanh thu';

    protected static ?string $pluralModelLabel = 'Chính sách doanh thu';

    protected static ?string $recordTitleAttribute = 'version';

    public static function form(Schema $schema): Schema
    {
        return RevenuePolicyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RevenuePoliciesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRevenuePolicies::route('/'),
            'create' => CreateRevenuePolicy::route('/create'),
            'view' => ViewRevenuePolicy::route('/{record}'),
        ];
    }
}
