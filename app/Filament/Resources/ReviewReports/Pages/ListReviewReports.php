<?php

namespace App\Filament\Resources\ReviewReports\Pages;

use App\Filament\Resources\ReviewReports\ReviewReportResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListReviewReports extends ListRecords
{
    protected static string $resource = ReviewReportResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
