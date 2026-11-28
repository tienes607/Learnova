<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Support\UserAccountActions;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditInstructor extends EditRecord
{
    protected static string $resource = InstructorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Xem'),
            UserAccountActions::changeRoleAction(
                afterAction: fn () => $this->refreshFormData(['role']),
            ),
            UserAccountActions::lockAction(
                name: 'lockAccount',
                isInstructor: true,
                afterAction: fn () => $this->refreshFormData(['status']),
            ),
            UserAccountActions::unlockAction(
                name: 'unlockAccount',
                isInstructor: true,
                afterAction: fn () => $this->refreshFormData(['status']),
            ),
            UserAccountActions::deleteInstructorAction(label: 'Xóa giảng viên'),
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
        return 'Cập nhật thông tin giảng viên thành công.';
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }
}
