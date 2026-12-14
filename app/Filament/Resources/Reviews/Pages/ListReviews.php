<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\ListsRecordsByStatus;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListReviews extends ListRecords
{
    use HandlesTableLoadFailures;
    use HasTableWidthToggle;
    use ListsRecordsByStatus;

    protected const STATUS_LABELS = ReviewsTable::STATUS_LABELS;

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
}
