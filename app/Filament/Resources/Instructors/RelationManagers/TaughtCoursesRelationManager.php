<?php

namespace App\Filament\Resources\Instructors\RelationManagers;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Courses\Tables\CoursesTable;
use App\Models\Course;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class TaughtCoursesRelationManager extends RelationManager
{
    protected static string $relationship = 'taughtCourses';

    protected static ?string $title = 'Danh sách khóa học của giảng viên';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return CoursesTable::catalog($table, showInstructor: false)
            ->recordTitleAttribute('title')
            ->recordActions([
                ViewAction::make()
                    ->label('Xem khóa học')
                    ->url(fn (Course $record): string => CourseResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
