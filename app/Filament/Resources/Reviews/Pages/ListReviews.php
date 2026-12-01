<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListReviews extends ListRecords
{
    protected static string $resource = ReviewResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    public function updatedTableRecordsPerPage(): void
    {
        $perPage = $this->tableRecordsPerPage;
        $pageOptions = array_map(strval(...), $this->getTable()->getPaginationPageOptions());

        if (is_int($perPage)) {
            $perPage = (string) $perPage;
        }

        if (! in_array($perPage, $pageOptions, true)) {
            $this->tableRecordsPerPage = $this->getDefaultTableRecordsPerPageSelectOption();
        }

        parent::updatedTableRecordsPerPage();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
