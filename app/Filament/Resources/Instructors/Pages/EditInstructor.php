<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Support\HasRecordFormActions;
use App\Filament\Support\UserAccountActions;
use App\Services\UserAccountGovernance;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditInstructor extends EditRecord
{
    use HasRecordFormActions;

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
        return 'Cập nhật thông tin giảng viên thành công.';
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }
}
