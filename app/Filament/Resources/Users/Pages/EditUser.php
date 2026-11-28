<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\UserAccountActions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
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
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->getRecord()->id === auth()->id()) {
            $data['role'] = $this->getRecord()->role;
        }

        return $data;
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
