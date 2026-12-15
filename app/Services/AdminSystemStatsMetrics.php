<?php

namespace App\Services;

use App\Filament\Support\ReportDateRange;
use App\Models\Course;
use App\Models\FinancialAdjustment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class AdminSystemStatsMetrics
{
    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{
     *     total_users: int,
     *     total_courses: int,
     *     total_orders: int,
     *     verified_payment_count: int,
     *     verified_payment_total: string,
     *     external_refund_count: int,
     *     external_refund_total: string,
     *     manual_adjustment_count: int,
     *     manual_adjustment_total: string,
     *     reversal_adjustment_count: int,
     *     reversal_adjustment_total: string,
     *     generated_at: int
     * }
     */
    public function getMetrics(?array $filters = null): array
    {
        $period = ReportDateRange::fromFilters($filters);
        $cacheKey = implode('.', [
            'admin.system-stats.metrics.v5',
            Payment::revenueEnvironment(),
            $period->start?->toDateString() ?? 'any',
            $period->end?->toDateString() ?? 'any',
        ]);

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($period): array {
            $refunds = $period->apply(Payment::query()->externalRefunds(), 'payments.reconciled_at')->toBase()
                ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(amount), 0) AS total')->first();
            $payments = $period->apply(Payment::query()->verifiedSettlement(), 'payments.succeeded_at')
                ->toBase()
                ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(amount), 0) AS total')
                ->first();

            $adjustments = $period->apply(FinancialAdjustment::query()->revenueAdjustments(), 'financial_adjustments.effective_at')
                ->toBase()
                ->select('kind')
                ->selectRaw('COUNT(*) AS entries, SUM(basis_delta) AS total')
                ->groupBy('kind')
                ->get()
                ->keyBy('kind');

            return [
                'total_users' => $period->apply(User::query(), 'users.created_at')->count(),
                'total_courses' => $period->apply(Course::query(), 'courses.created_at')->count(),
                'total_orders' => $period->apply(Order::query(), 'orders.created_at')->count(),
                'verified_payment_count' => (int) $payments->entries,
                'verified_payment_total' => (string) $payments->total,
                'external_refund_count' => (int) $refunds->entries,
                'external_refund_total' => (string) $refunds->total,
                'manual_adjustment_count' => (int) ($adjustments->get('manual')->entries ?? 0),
                'manual_adjustment_total' => (string) ($adjustments->get('manual')->total ?? 0),
                'reversal_adjustment_count' => (int) ($adjustments->get('reversal')->entries ?? 0),
                'reversal_adjustment_total' => (string) ($adjustments->get('reversal')->total ?? 0),
                'generated_at' => now()->timestamp,
            ];
        });
    }
}
