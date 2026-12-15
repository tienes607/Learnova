<?php

namespace App\Filament\Support;

use App\Models\FinancialAdjustment;
use App\Models\Payment;
use Carbon\Carbon;

class RevenueReportDateRange
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function fromFilters(array $filters): array
    {
        return ReportDateRange::withThirtyDayDefault($filters, static fn (): ?string => collect([
            Payment::query()->verifiedSettlement()->min('succeeded_at'),
            Payment::query()->externalRefunds()->min('reconciled_at'),
            FinancialAdjustment::query()->revenueAdjustments()->min('effective_at'),
        ])->min());
    }

    public static function grouping(Carbon $start, Carbon $end): string
    {
        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;

        return match (true) {
            $days > 180 => 'month',
            $days > 45 => 'week',
            default => 'day',
        };
    }
}
