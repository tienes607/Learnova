<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Support\HasTableWidthToggle;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInstructors extends ListRecords
{
    use HasTableWidthToggle;

    protected static string $resource = InstructorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getTableWidthAction(),
            CreateAction::make()->label('Thêm giảng viên'),
        ];
    }
}
