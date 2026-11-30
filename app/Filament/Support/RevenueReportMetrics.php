<?php

namespace App\Filament\Support;

use App\Models\FinancialAdjustment;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class RevenueReportMetrics
{
    /**
     * @return array{payment_total: float, adjustment_total: float, adjusted_total: float, payment_count: int}
     */
    public function summary(Carbon $start, Carbon $end): array
    {
        $payments = $this->verifiedPayments()
            ->whereBetween('payments.succeeded_at', [$start, $end]);

        $paymentTotal = (float) (clone $payments)->sum('payments.amount');
        $paymentCount = (clone $payments)->count('payments.id');
        $adjustmentTotal = (float) $this->verifiedAdjustments()
            ->whereBetween('financial_adjustments.effective_at', [$start, $end])
            ->sum('financial_adjustments.basis_delta');

        return [
            'payment_total' => $paymentTotal,
            'adjustment_total' => $adjustmentTotal,
            'adjusted_total' => $paymentTotal + $adjustmentTotal,
            'payment_count' => $paymentCount,
        ];
    }

    /**
     * @return array{labels: list<string>, payments: list<float>, adjustments: list<float>}
     */
    public function trend(Carbon $start, Carbon $end, string $grouping): array
    {
        $paymentPeriodExpression = match ($grouping) {
            'week' => 'YEARWEEK(payments.succeeded_at, 3)',
            'month' => "DATE_FORMAT(payments.succeeded_at, '%Y-%m')",
            default => 'DATE(payments.succeeded_at)',
        };
        $adjustmentPeriodExpression = match ($grouping) {
            'week' => 'YEARWEEK(financial_adjustments.effective_at, 3)',
            'month' => "DATE_FORMAT(financial_adjustments.effective_at, '%Y-%m')",
            default => 'DATE(financial_adjustments.effective_at)',
        };

        $paymentsByPeriod = $this->verifiedPayments()
            ->whereBetween('payments.succeeded_at', [$start, $end])
            ->selectRaw("{$paymentPeriodExpression} as period, SUM(payments.amount) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $adjustmentsByPeriod = $this->verifiedAdjustments()
            ->whereBetween('financial_adjustments.effective_at', [$start, $end])
            ->selectRaw("{$adjustmentPeriodExpression} as period, SUM(financial_adjustments.basis_delta) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        if ($paymentsByPeriod->isEmpty() && $adjustmentsByPeriod->isEmpty()) {
            return [
                'labels' => [],
                'payments' => [],
                'adjustments' => [],
            ];
        }

        $labels = [];
        $paymentAmounts = [];
        $adjustmentAmounts = [];
        $current = match ($grouping) {
            'week' => $start->copy()->startOfWeek(),
            'month' => $start->copy()->startOfMonth(),
            default => $start->copy()->startOfDay(),
        };

        while ($current->lte($end)) {
            $key = match ($grouping) {
                'week' => (string) $current->format('oW'),
                'month' => $current->format('Y-m'),
                default => $current->format('Y-m-d'),
            };
            $labels[] = match ($grouping) {
                'month' => $current->format('m/Y'),
                default => $current->format('d/m'),
            };
            $paymentAmounts[] = isset($paymentsByPeriod[$key]) ? (float) $paymentsByPeriod[$key]->total : 0.0;
            $adjustmentAmounts[] = isset($adjustmentsByPeriod[$key]) ? (float) $adjustmentsByPeriod[$key]->total : 0.0;
            $current = match ($grouping) {
                'week' => $current->addWeek(),
                'month' => $current->addMonth(),
                default => $current->addDay(),
            };
        }

        return [
            'labels' => $labels,
            'payments' => $paymentAmounts,
            'adjustments' => $adjustmentAmounts,
        ];
    }

    private function verifiedPayments(): Builder
    {
        return Payment::query()
            ->where('payments.status', 'succeeded')
            ->whereNotNull('payments.verified_at')
            ->whereNotNull('payments.succeeded_at')
            ->whereHas('order', function (Builder $query): void {
                $query->whereColumn('orders.settled_payment_id', 'payments.id');
            });
    }

    private function verifiedAdjustments(): Builder
    {
        return FinancialAdjustment::query()
            ->whereIn('financial_adjustments.kind', ['manual', 'reversal'])
            ->whereHas('allocation.payment', function (Builder $query): void {
                $query
                    ->where('payments.status', 'succeeded')
                    ->whereNotNull('payments.verified_at')
                    ->whereNotNull('payments.succeeded_at')
                    ->whereHas('order', function (Builder $orderQuery): void {
                        $orderQuery->whereColumn('orders.settled_payment_id', 'payments.id');
                    });
            });
    }
}
