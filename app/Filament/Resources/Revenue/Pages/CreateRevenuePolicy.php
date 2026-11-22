<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRevenuePolicy extends CreateRecord
{
    protected static string $resource = RevenuePolicyResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }
}
