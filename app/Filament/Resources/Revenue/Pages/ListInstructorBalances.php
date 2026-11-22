<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use Filament\Resources\Pages\ListRecords;

class ListInstructorBalances extends ListRecords
{
    protected static string $resource = InstructorBalanceResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
