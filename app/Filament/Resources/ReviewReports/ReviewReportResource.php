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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use UnitEnum;

class ReviewReportResource extends Resource
{
    protected static ?string $model = ReviewReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $navigationLabel = 'Báo cáo vi phạm';

    protected static string|UnitEnum|null $navigationGroup = 'Kiểm duyệt đánh giá';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Báo cáo';

    protected static ?string $pluralModelLabel = 'Báo cáo vi phạm';

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::query()
            ->where('status', 'pending')
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'review.enrollment.course' => fn (BelongsTo $course): Builder => $course->getQuery()->withTrashed(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviewReports::route('/'),
            'view' => ViewReviewReport::route('/{record}'),
        ];
    }
}
