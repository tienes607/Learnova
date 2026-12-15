<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Filament\Resources\Revenue\Tables\InstructorBalancesTable;
use App\Filament\Support\HasTableWidthToggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListInstructorBalances extends ListRecords
{
    use HasTableWidthToggle;

    protected static string $resource = InstructorBalanceResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('Tất cả')];

        foreach (InstructorBalancesTable::PAYOUT_STATUS_LABELS as $status => $label) {
            $tabs[$status] = Tab::make($label)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->having('payout_status', '=', $status));
        }

        return $tabs;
    }
}
