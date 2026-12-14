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
    public function getMetrics(): array
    {
        return Cache::remember('admin.system-stats.metrics.v4.'.Payment::revenueEnvironment(), now()->addMinutes(5), function (): array {
            $refunds = Payment::query()->externalRefunds()->toBase()
                ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(amount), 0) AS total')->first();
            $payments = Payment::query()
                ->verifiedSettlement()
                ->toBase()
                ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(amount), 0) AS total')
                ->first();

            $adjustments = FinancialAdjustment::query()
                ->revenueAdjustments()
                ->toBase()
                ->select('kind')
                ->selectRaw('COUNT(*) AS entries, SUM(basis_delta) AS total')
                ->groupBy('kind')
                ->get()
                ->keyBy('kind');

            return [
                'total_users' => User::query()->count(),
                'total_courses' => Course::query()->count(),
                'total_orders' => Order::query()->count(),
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
