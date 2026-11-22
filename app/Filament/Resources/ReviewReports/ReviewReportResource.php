<?php

namespace App\Filament\Resources\ReviewReports;

use App\Filament\Resources\ReviewReports\Pages\ListReviewReports;
use App\Filament\Resources\ReviewReports\Pages\ViewReviewReport;
use App\Filament\Resources\ReviewReports\Tables\ReviewReportsTable;
use App\Models\ReviewReport;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ReviewReportResource extends Resource
{
    protected static ?string $model = ReviewReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $navigationLabel = 'Báo cáo Review';

    protected static string|UnitEnum|null $navigationGroup = 'Quản lý Nội dung';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Báo cáo';

    protected static ?string $pluralModelLabel = 'Báo cáo Review';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return ReviewReportsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviewReports::route('/'),
            'view' => ViewReviewReport::route('/{record}'),
        ];
    }
}
