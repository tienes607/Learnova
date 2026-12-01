<?php

namespace App\Filament\Support;

use App\Models\FinancialAdjustment;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class RevenueReportMetrics
{
    /**
     * @return array{payment_total: float, adjustment_total: float, adjusted_total: float, payment_count: int}
     */
    public function summary(Carbon $start, Carbon $end): array
    {
        $payments = $this->verifiedPayments($start, $end);

        $paymentTotal = (float) (clone $payments)->sum('payments.amount');
        $paymentCount = (clone $payments)->count('payments.id');
        $adjustmentTotal = (float) $this->verifiedAdjustments($start, $end)
            ->sum('financial_adjustments.basis_delta');

        return [
            'payment_total' => $paymentTotal,
            'adjustment_total' => $adjustmentTotal,
            'adjusted_total' => $paymentTotal + $adjustmentTotal,
            'payment_count' => $paymentCount,
        ];
    }

    /**
     * @return array{labels: list<string>, periods: list<array{from: string, until: string}>, payments: list<float>, adjustments: list<float>}
     */
    public function trend(Carbon $start, Carbon $end, string $grouping): array
    {
        $paymentPeriodExpression = match ($grouping) {
            'year' => 'YEAR(payments.succeeded_at)',
            'week' => 'YEARWEEK(payments.succeeded_at, 3)',
            'month' => "DATE_FORMAT(payments.succeeded_at, '%Y-%m')",
            default => 'DATE(payments.succeeded_at)',
        };
        $adjustmentPeriodExpression = match ($grouping) {
            'year' => 'YEAR(financial_adjustments.effective_at)',
            'week' => 'YEARWEEK(financial_adjustments.effective_at, 3)',
            'month' => "DATE_FORMAT(financial_adjustments.effective_at, '%Y-%m')",
            default => 'DATE(financial_adjustments.effective_at)',
        };

        $paymentsByPeriod = $this->verifiedPayments($start, $end)
            ->selectRaw("{$paymentPeriodExpression} as period, SUM(payments.amount) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $adjustmentsByPeriod = $this->verifiedAdjustments($start, $end)
            ->selectRaw("{$adjustmentPeriodExpression} as period, SUM(financial_adjustments.basis_delta) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        if ($paymentsByPeriod->isEmpty() && $adjustmentsByPeriod->isEmpty()) {
            return [
                'labels' => [],
                'periods' => [],
                'payments' => [],
                'adjustments' => [],
            ];
        }

        $labels = [];
        $periods = [];
        $paymentAmounts = [];
        $adjustmentAmounts = [];
        $current = match ($grouping) {
            'year' => $start->copy()->startOfYear(),
            'week' => $start->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $start->copy()->startOfMonth(),
            default => $start->copy()->startOfDay(),
        };

        $labelFormat = match ($grouping) {
            'year' => 'Y',
            'month' => 'm/Y',
            default => $current->year === $end->year ? 'd/m' : 'd/m/Y',
        };

        while ($current->lte($end)) {
            $key = match ($grouping) {
                'year' => $current->format('Y'),
                'week' => (string) $current->format('oW'),
                'month' => $current->format('Y-m'),
                default => $current->format('Y-m-d'),
            };
            $labels[] = $current->format($labelFormat);
            $paymentAmounts[] = isset($paymentsByPeriod[$key]) ? (float) $paymentsByPeriod[$key]->total : 0.0;
            $adjustmentAmounts[] = isset($adjustmentsByPeriod[$key]) ? (float) $adjustmentsByPeriod[$key]->total : 0.0;
            $periodStart = $current->max($start)->toDateString();
            $current = match ($grouping) {
                'year' => $current->addYear(),
                'week' => $current->addWeek(),
                'month' => $current->addMonth(),
                default => $current->addDay(),
            };
            $periods[] = [
                'from' => $periodStart,
                'until' => $current->copy()->subMicrosecond()->min($end)->format('Y-m-d H:i:s.u'),
            ];
        }

        return [
            'labels' => $labels,
            'periods' => $periods,
            'payments' => $paymentAmounts,
            'adjustments' => $adjustmentAmounts,
        ];
    }

    public function detailRows(Carbon $start, Carbon $end, string $type): QueryBuilder
    {
        $payments = $this->verifiedPayments($start, $end)
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->select('orders.id as order_id', 'orders.order_number', 'orders.course_title', 'payments.provider_transaction_id', 'payments.amount')
            ->selectRaw("CONCAT('payment-', payments.id) as `key`, 'payment' as kind, payments.succeeded_at as occurred_at, NULL as reason")
            ->toBase();
        $adjustments = $this->verifiedAdjustments($start, $end)
            ->join('revenue_allocations', 'revenue_allocations.id', '=', 'financial_adjustments.allocation_id')
            ->join('payments', 'payments.id', '=', 'revenue_allocations.payment_id')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->select('orders.id as order_id', 'orders.order_number', 'orders.course_title', 'payments.provider_transaction_id', 'financial_adjustments.basis_delta as amount')
            ->selectRaw("CONCAT('adjustment-', financial_adjustments.id) as `key`, financial_adjustments.kind, financial_adjustments.effective_at as occurred_at, financial_adjustments.reason")
            ->toBase();

        $rows = match ($type) {
            'payments' => $payments,
            'adjustments' => $adjustments,
            default => $payments->unionAll($adjustments),
        };

        return $rows->orderByDesc('occurred_at')->orderBy('key');
    }

    private function verifiedPayments(Carbon $start, Carbon $end): Builder
    {
        return Payment::query()
            ->where('payments.status', 'succeeded')
            ->whereBetween('payments.succeeded_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')])
            ->whereNotNull('payments.verified_at')
            ->whereNotNull('payments.succeeded_at')
            ->whereHas('order', function (Builder $query): void {
                $query->whereColumn('orders.settled_payment_id', 'payments.id');
            });
    }

    private function verifiedAdjustments(Carbon $start, Carbon $end): Builder
    {
        return FinancialAdjustment::query()
            ->whereIn('financial_adjustments.kind', ['manual', 'reversal'])
            ->whereBetween('financial_adjustments.effective_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')])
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
