<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Support\HandlesMissingTableRecords;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\UserAccountActions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInstructors extends ListRecords
{
    use HandlesMissingTableRecords;
    use HandlesTableLoadFailures;
    use HasTableWidthToggle;

    protected const MISSING_RECORD_MESSAGE = UserAccountActions::ACCOUNT_NOT_FOUND;

    protected static string $resource = InstructorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getTableWidthAction(),
            CreateAction::make()->label('Thêm giảng viên'),
        ];
    }
}
