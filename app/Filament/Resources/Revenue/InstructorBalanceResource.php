<?php

namespace App\Filament\Resources\Revenue;

use App\Filament\Resources\Revenue\Pages\ListInstructorBalances;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\Tables\InstructorBalancesTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class InstructorBalanceResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'instructor-balances';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Số dư giảng viên';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Số dư Giảng viên';

    protected static ?string $pluralModelLabel = 'Số dư Giảng viên';

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasPermission('payouts.manage') ?? false;
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof User && $record->role === 'instructor' && static::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('role', 'instructor');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return InstructorBalancesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInstructorBalances::route('/'),
            'view' => ViewInstructorBalance::route('/{record}'),
        ];
    }
}
