<?php

namespace App\Services;

use App\Models\Course;
use App\Models\FinancialAdjustment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class AdminSystemStatsMetrics
{
    /**
     * @return array{
     *     total_users: int,
     *     total_courses: int,
     *     total_orders: int,
     *     verified_payment_count: int,
     *     verified_payment_total: int|float|string,
     *     manual_adjustment_total: int|float|string,
     *     reversal_adjustment_total: int|float|string
     * }
     */
    public function getMetrics(): array
    {
        return Cache::remember('admin.system-stats.metrics', now()->addMinutes(5), function (): array {
            $settledVerifiedPaymentsQuery = Payment::query()
                ->where('status', 'succeeded')
                ->whereNotNull('verified_at')
                ->whereHas('settledOrder');

            $adjustmentAmounts = FinancialAdjustment::query()
                ->whereIn('kind', ['manual', 'reversal'])
                ->select('kind')
                ->selectRaw('SUM(basis_delta) AS amount')
                ->groupBy('kind')
                ->pluck('amount', 'kind');

            return [
                'total_users' => User::query()->count(),
                'total_courses' => Course::query()->count(),
                'total_orders' => Order::query()->count(),
                'verified_payment_count' => (clone $settledVerifiedPaymentsQuery)->count(),
                'verified_payment_total' => (clone $settledVerifiedPaymentsQuery)->sum('amount'),
                'manual_adjustment_total' => $adjustmentAmounts->get('manual', 0),
                'reversal_adjustment_total' => $adjustmentAmounts->get('reversal', 0),
            ];
        });
    }
}
