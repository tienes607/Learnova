<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\HandlesMissingTableRecords;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\UserAccountActions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    use HandlesMissingTableRecords;
    use HandlesTableLoadFailures;
    use HasTableWidthToggle;

    protected const MISSING_RECORD_MESSAGE = UserAccountActions::ACCOUNT_NOT_FOUND;

    protected static string $resource = UserResource::class;

    protected function applyGlobalSearchToTableQuery(Builder $query): Builder
    {
        if (preg_match('/^[%_\s]+$/u', trim((string) $this->getTableSearch()))) {
            return $query->whereRaw('1 = 0');
        }

        return parent::applyGlobalSearchToTableQuery($query);
    }

    /** @return array<string> */
    protected function extractTableSearchWords(string $search): array
    {
        return array_map(
            static fn (string $word): string => addcslashes($word, '\\%_'),
            parent::extractTableSearchWords($search),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getTableWidthAction(),
            CreateAction::make()->label('Thêm học viên'),
        ];
    }
}
