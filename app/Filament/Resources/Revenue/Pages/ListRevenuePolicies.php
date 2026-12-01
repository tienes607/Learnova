<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRevenuePolicies extends ListRecords
{
    protected static string $resource = RevenuePolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tạo chính sách'),
        ];
    }
}
