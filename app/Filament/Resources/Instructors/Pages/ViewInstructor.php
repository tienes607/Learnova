<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Resources\Instructors\RelationManagers\TaughtCoursesRelationManager;
use App\Filament\Support\UserAccountActions;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;

class ViewInstructor extends ViewRecord
{
    protected static string $resource = InstructorResource::class;

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Không tìm thấy thông tin giảng viên.')
                ->danger()
                ->send();

            throw new HttpResponseException(redirect(static::getResource()::getUrl('index')));
        }
    }

    protected function getAllRelationManagers(): array
    {
        return [TaughtCoursesRelationManager::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Chỉnh sửa'),
            UserAccountActions::changeRoleAction(),
            UserAccountActions::lockAction(name: 'lockAccount', isInstructor: true),
            UserAccountActions::unlockAction(name: 'unlockAccount', isInstructor: true),
            UserAccountActions::deleteInstructorAction(label: 'Xóa giảng viên'),
        ];
    }
}
