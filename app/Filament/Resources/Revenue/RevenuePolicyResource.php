<?php

namespace App\Filament\Resources\Revenue;

use App\Filament\Resources\Revenue\Pages\CreateRevenuePolicy;
use App\Filament\Resources\Revenue\Pages\EditRevenuePolicy;
use App\Filament\Resources\Revenue\Pages\ListRevenuePolicies;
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
    protected static ?string $model = RevenuePolicy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Chính sách Doanh thu';

    protected static string|UnitEnum|null $navigationGroup = 'Quản lý Doanh thu';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Chính sách Doanh thu';

    protected static ?string $pluralModelLabel = 'Chính sách Doanh thu';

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
            'edit' => EditRevenuePolicy::route('/{record}/edit'),
        ];
    }
}
