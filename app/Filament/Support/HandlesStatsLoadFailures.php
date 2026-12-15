<?php

namespace App\Filament\Support;

use Filament\Widgets\StatsOverviewWidget\Stat;
use PDOException;

trait HandlesStatsLoadFailures
{
    /** @return array<Stat> */
    protected function getCachedStats(): array
    {
        try {
            return parent::getCachedStats();
        } catch (PDOException $exception) {
            return $this->cachedStats = [
                Stat::make('Không thể tải dữ liệu', '—')
                    ->description(DatabaseFailure::report($exception))
                    ->descriptionIcon('heroicon-o-exclamation-triangle')
                    ->color('danger'),
            ];
        }
    }
}
