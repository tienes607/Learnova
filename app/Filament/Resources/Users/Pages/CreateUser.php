<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Tạo tài khoản học viên thành công.';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Ensure role defaults to student when creating from student management
        if (empty($data['role'])) {
            $data['role'] = 'student';
        }

        return $data;
    }
}
