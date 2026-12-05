<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\UserAccountActions;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Không tìm thấy thông tin tài khoản.')
                ->danger()
                ->send();

            throw new HttpResponseException(redirect(static::getResource()::getUrl('index')));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Chỉnh sửa'),
            UserAccountActions::changeRoleAction(),
            UserAccountActions::lockAction(name: 'lockAccount'),
            UserAccountActions::unlockAction(name: 'unlockAccount'),
            UserAccountActions::deleteStudentAction(label: 'Xóa học viên'),
        ];
    }
}
