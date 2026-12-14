<?php

namespace App\Filament\Support;

use PDOException;

trait HandlesChartLoadFailures
{
    /** @return array<string, mixed> */
    protected function getCachedData(): array
    {
        try {
            return parent::getCachedData();
        } catch (PDOException $exception) {
            $this->emptyStateHeading = 'Không thể tải dữ liệu';
            $this->emptyStateDescription = DatabaseFailure::report($exception);

            return $this->cachedData = [];
        }
    }
}
