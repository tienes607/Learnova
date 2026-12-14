<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PDOException;

trait HandlesTableLoadFailures
{
    public function getTableRecords(): Collection|Paginator|CursorPaginator
    {
        try {
            return parent::getTableRecords();
        } catch (PDOException $exception) {
            $heading = $this instanceof ListRecords
                ? 'Không thể tải danh sách '.Str::lower(static::getResource()::getPluralModelLabel()).'.'
                : 'Không thể tải dữ liệu';

            $this->getTable()
                ->emptyStateHeading($heading)
                ->emptyStateDescription(DatabaseFailure::report($exception))
                ->emptyStateIcon(Heroicon::OutlinedExclamationTriangle)
                ->emptyStateActions([Action::make('retry')->label('Tải lại')->action('$refresh')]);

            return $this->cachedTableRecords = $this->getTable()->isPaginated()
                ? new LengthAwarePaginator([], 0, max(1, (int) $this->getTableRecordsPerPage()))
                : collect();
        }
    }
}
