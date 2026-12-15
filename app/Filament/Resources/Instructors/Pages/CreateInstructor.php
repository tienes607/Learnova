<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Support\HasRecordFormActions;
use App\Filament\Support\RemembersNewFormData;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Filament\Resources\Pages\CreateRecord;

class CreateInstructor extends CreateRecord
{
    use HasRecordFormActions;
    use RemembersNewFormData;

    protected static string $resource = InstructorResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Tạo tài khoản giảng viên thành công.';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): User
    {
        return app(UserAccountGovernance::class)->createAccount(auth()->user(), $data, 'instructor');
    }
}
