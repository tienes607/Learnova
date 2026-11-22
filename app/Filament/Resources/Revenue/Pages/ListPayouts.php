<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\PayoutResource;
use Filament\Resources\Pages\ListRecords;

class ListPayouts extends ListRecords
{
    protected static string $resource = PayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
