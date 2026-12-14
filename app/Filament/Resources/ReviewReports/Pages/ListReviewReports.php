<?php

namespace App\Filament\Resources\ReviewReports\Pages;

use App\Filament\Resources\ReviewReports\ReviewReportResource;
use App\Filament\Resources\ReviewReports\Tables\ReviewReportsTable;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\ListsRecordsByStatus;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListReviewReports extends ListRecords
{
    use HandlesTableLoadFailures;
    use HasTableWidthToggle;
    use ListsRecordsByStatus;

    protected const STATUS_LABELS = ReviewReportsTable::STATUS_LABELS;

    protected static string $resource = ReviewReportResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;
}
