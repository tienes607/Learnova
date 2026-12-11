<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListInstructorBalances extends ListRecords
{
    protected static string $resource = InstructorBalanceResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
