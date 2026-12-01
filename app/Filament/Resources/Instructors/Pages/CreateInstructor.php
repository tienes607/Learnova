<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateInstructor extends CreateRecord
{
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
        $user = new User(Arr::except($data, ['role', 'status']));
        $user->forceFill([
            'role' => $data['role'] ?? 'instructor',
            'status' => $data['status'] ?? 'active',
        ])->saveOrFail();

        return $user;
    }
}
