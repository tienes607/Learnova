<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\HasRecordFormActions;
use App\Filament\Support\UserAccountActions;
use App\Services\UserAccountGovernance;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    use HasRecordFormActions;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UserAccountActions::changeRoleAction(
                afterAction: fn () => $this->refreshFormData(['role']),
            ),
            UserAccountActions::lockAction(
                name: 'lockAccount',
                afterAction: fn () => $this->refreshFormData(['status']),
            ),
            UserAccountActions::unlockAction(
                name: 'unlockAccount',
                afterAction: fn () => $this->refreshFormData(['status']),
            ),
            UserAccountActions::deleteStudentAction(label: 'Xóa học viên'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(UserAccountGovernance::class)->updateProfile(auth()->user(), $record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Cập nhật thông tin học viên thành công.';
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }
}
