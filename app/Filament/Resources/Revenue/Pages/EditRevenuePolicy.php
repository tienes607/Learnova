<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRevenuePolicy extends EditRecord
{
    protected static string $resource = RevenuePolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
