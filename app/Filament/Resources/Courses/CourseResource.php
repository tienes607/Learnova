<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Filament\Resources\Courses\Schemas\CourseForm;
use App\Filament\Resources\Courses\Tables\CoursesTable;
use App\Models\Course;
use App\Models\CourseSubmission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

use function Filament\Support\original_request;

class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Tất cả khóa học';

    protected static string|UnitEnum|null $navigationGroup = 'Khóa học';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Khóa học';

    protected static ?string $pluralModelLabel = 'Khóa học';

    public static function getPendingSubmissionCount(): int
    {
        return CourseSubmission::query()
            ->where('status', 'pending')
            ->whereHas('course', fn (Builder $query): Builder => $query->whereNull('deleted_at'))
            ->count();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getPendingSubmissionCount();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        $items[0]->isActiveWhen(fn (): bool => original_request()->routeIs(static::getNavigationItemActiveRoutePattern())
            && original_request()->query('tab') !== 'pending');

        return $items;
    }

    public static function form(Schema $schema): Schema
    {
        return CourseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CoursesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereNull('courses.deleted_at')
            ->with([
                'instructor',
                'category',
                'latestSubmission',
                'pendingSubmission',
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourses::route('/'),
            'view' => ViewCourse::route('/{record}'),
            'edit' => EditCourse::route('/{record}/edit'),
        ];
    }
}
