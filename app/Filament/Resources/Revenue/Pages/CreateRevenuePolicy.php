<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use App\Models\RevenuePolicy;
use App\Models\User;
use App\Services\PublishRevenuePolicy;
use Filament\Resources\Pages\CreateRecord;

class CreateRevenuePolicy extends CreateRecord
{
    protected static string $resource = RevenuePolicyResource::class;

    protected static ?string $title = 'Tạo chính sách doanh thu';

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): RevenuePolicy
    {
        $approver = filament()->auth()->user();
        abort_unless($approver instanceof User, 403);

        return app(PublishRevenuePolicy::class)->publish($approver, $data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Đã lưu chính sách doanh thu mới.';
    }
}
