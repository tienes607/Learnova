<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Support\HasTableWidthToggle;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ListPayouts extends ListRecords
{
    use HasTableWidthToggle;

    protected static string $resource = PayoutResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [
            $this->getTableWidthAction(),
            Action::make('instructor_balances')
                ->label('Chọn giảng viên để chi trả')
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(fn (): string => InstructorBalanceResource::getUrl()),
        ];
    }
}
