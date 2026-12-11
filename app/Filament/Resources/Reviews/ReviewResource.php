<?php

namespace App\Filament\Resources\Reviews;

use App\Filament\Resources\Reviews\Pages\ListCourseFiveStarReviews;
use App\Filament\Resources\Reviews\Pages\ListCourseLowRatedReviews;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Models\Review;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use UnitEnum;

class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $navigationLabel = 'Tất cả đánh giá';

    protected static string|UnitEnum|null $navigationGroup = 'Kiểm duyệt đánh giá';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Đánh giá';

    protected static ?string $pluralModelLabel = 'Đánh giá';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return ReviewsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTrashed()
            ->with([
                'enrollment.learner' => fn (BelongsTo $relation): Builder => $relation->getQuery()->withTrashed(),
                'enrollment.course' => fn (BelongsTo $relation): Builder => $relation->getQuery()->withTrashed(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviews::route('/'),
            'course-five-star-reviews' => ListCourseFiveStarReviews::route('/course/{course}/five-star-reviews'),
            'course-low-ratings' => ListCourseLowRatedReviews::route('/course/{course}/low-ratings'),
            'view' => ViewReview::route('/{record}'),
        ];
    }
}
