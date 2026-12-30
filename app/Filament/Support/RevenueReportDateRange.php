<?php

namespace App\Filament\Support;

use App\Models\FinancialAdjustment;
use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class RevenueReportDateRange
{
    public const INVALID_RANGE = 'Chọn khoảng thời gian hợp lệ.';

    /** @param array<string, mixed> $filters */
    public static function invalidField(array $filters): ?string
    {
        $range = ReportDateRange::fromFilters($filters);

        if (filled($filters['startDate'] ?? null) && ! $range->start) {
            return 'startDate';
        }

        if (filled($filters['endDate'] ?? null) && ! $range->end) {
            return 'endDate';
        }

        if ($range->start?->gt($range->end ?? Carbon::now())) {
            return $range->end ? 'endDate' : 'startDate';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function fromFilters(array $filters): array
    {
        if ($field = self::invalidField($filters)) {
            throw ValidationException::withMessages([$field => self::INVALID_RANGE]);
        }

        return ReportDateRange::withThirtyDayDefault($filters, static fn (): ?string => collect([
            Order::query()->min('created_at'),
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
