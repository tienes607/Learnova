<?php

namespace App\Filament\Support;

use App\Models\Category;
use App\Models\Course;
use App\Models\FinancialAdjustment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Review;
use Brick\Math\BigInteger;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class RevenueReportMetrics
{
    /**
     * @return array{payment_total: float, adjustment_total: float, external_refund_total: float, adjusted_total: float, payment_count: int, buyer_count: int, course_count: int, instructor_count: int, average_payment: float}
     */
    public function summary(Carbon $start, Carbon $end): array
    {
        $sales = $this->verifiedSales($start, $end)
            ->selectRaw('SUM(payments.amount) as payment_total, COUNT(*) as payment_count, AVG(payments.amount) as average_payment')
            ->selectRaw('COUNT(DISTINCT orders.user_id) as buyer_count, COUNT(DISTINCT orders.course_id) as course_count, COUNT(DISTINCT orders.instructor_id) as instructor_count')
            ->first();
        $paymentTotal = (float) $sales->payment_total;
        $adjustmentTotal = (float) $this->verifiedAdjustments($start, $end)
            ->sum('financial_adjustments.basis_delta');

        return [
            'payment_total' => $paymentTotal,
            'adjustment_total' => $adjustmentTotal,
            'external_refund_total' => (float) $this->externalRefunds($start, $end)->sum('payments.amount'),
            'adjusted_total' => $paymentTotal + $adjustmentTotal,
            'payment_count' => (int) $sales->payment_count,
            'buyer_count' => (int) $sales->buyer_count,
            'course_count' => (int) $sales->course_count,
            'instructor_count' => (int) $sales->instructor_count,
            'average_payment' => (float) $sales->average_payment,
        ];
    }

    /** @return array{sales: string, previous_sales: string, previous_start: Carbon, previous_end: Carbon, platform: ?string, incomplete: int, orders: int, started: int, paid: int, granted: int, abandoned: int} */
    public function performance(Carbon $start, Carbon $end): array
    {
        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
        $previousStart = $start->copy()->subDays($days);
        $previousEnd = $start->copy()->subMicrosecond();
        $previous = $this->verifiedPayments($previousStart, $previousEnd)->sum('payments.amount');
        $sales = $this->verifiedSales($start, $end)
            ->leftJoin('revenue_allocations as a', 'a.payment_id', '=', 'payments.id')
            ->leftJoinSub(FinancialAdjustment::totalsByAllocation($end), 'deltas', 'deltas.allocation_id', '=', 'a.id')
            ->selectRaw('SUM(payments.amount) AS total')
            ->selectRaw('SUM(a.id IS NULL OR a.instructor_id <> orders.instructor_id OR a.basis_amount <> payments.amount
                OR (a.gateway_fee_amount IS NULL AND COALESCE(deltas.fee_confirmed, 0) = 0)) AS incomplete')
            ->selectRaw('SUM(payments.amount - a.instructor_amount - COALESCE(a.gateway_fee_amount, 0)
                + COALESCE(deltas.platform_delta, 0) - COALESCE(deltas.fee_delta, 0)) AS platform')
            ->first();

        return [
            'sales' => (string) BigInteger::of($sales->total ?? 0),
            'previous_sales' => (string) BigInteger::of($previous),
            'previous_start' => $previousStart,
            'previous_end' => $previousEnd,
            'platform' => $sales->incomplete ? null : (string) BigInteger::of($sales->platform ?? 0),
            'incomplete' => (int) $sales->incomplete,
            ...$this->checkoutFunnel($start, $end),
        ];
    }

    /** @return array{orders: int, started: int, paid: int, granted: int, abandoned: int} */
    public function checkoutFunnel(Carbon $start, Carbon $end): array
    {
        $attempts = fn (Builder $payments): Builder => $payments->where('provider', 'vnpay')
            ->where('environment', Payment::revenueEnvironment());
        $orders = Order::query()->select('orders.id', 'status', 'expires_at')
            ->whereBetween('orders.created_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')])
            ->where(fn (Builder $query): Builder => $query->doesntHave('payments')->orWhereHas('payments', $attempts))
            ->withExists([
                'payments as started' => $attempts,
                'settledPayment as paid' => fn (Builder $payments): Builder => $payments->verifiedSettlement(),
                'settledPayment as granted' => fn (Builder $payments): Builder => $payments->has('grant'),
            ]);
        $funnel = DB::query()->fromSub($orders, 'cohort')
            ->selectRaw('COUNT(*) AS orders, SUM(started) AS started, SUM(paid) AS paid, SUM(paid AND granted) AS granted_count')
            ->selectRaw("SUM(started = 0 AND (status = 'expired' OR (status = 'pending' AND expires_at <= ?))) AS abandoned",
                [now()->format('Y-m-d H:i:s.u')])->first();

        return [
            'orders' => (int) $funnel->orders,
            'started' => (int) $funnel->started,
            'paid' => (int) $funnel->paid,
            'granted' => (int) $funnel->granted_count,
            'abandoned' => (int) $funnel->abandoned,
        ];
    }

    /** @return Builder<Course> */
    public function topCourses(Carbon $start, Carbon $end): Builder
    {
        $totals = $this->verifiedSales($start, $end)
            ->select('orders.course_id')
            ->selectRaw('SUM(payments.amount) as payment_total, COUNT(*) as payment_count')
            ->groupBy('orders.course_id')
            ->orderByDesc('payment_total')
            ->orderBy('orders.course_id')
            ->limit(10);

        $ratings = Review::query()->published()
            ->join('enrollments', 'enrollments.id', '=', 'reviews.enrollment_id')
            ->select('enrollments.course_id')
            ->selectRaw('AVG(reviews.rating) AS average_rating, COUNT(*) AS review_count')
            ->groupBy('enrollments.course_id');

        return Course::withTrashed()
            ->joinSub($totals, 'sales', 'courses.id', '=', 'sales.course_id')
            ->leftJoinSub($ratings, 'ratings', 'courses.id', '=', 'ratings.course_id')
            ->select('courses.id', 'courses.title', 'sales.payment_total', 'sales.payment_count')
            ->addSelect('ratings.average_rating', 'ratings.review_count')
            ->orderByDesc('sales.payment_total')
            ->orderBy('courses.id');
    }

    /** @return Builder<Category> */
    public function categoryRevenue(Carbon $start, Carbon $end): Builder
    {
        $totals = $this->verifiedSales($start, $end)
            ->join('course_revisions', 'course_revisions.id', '=', 'orders.purchased_revision_id')
            ->select('course_revisions.category_id')
            ->selectRaw('SUM(payments.amount) as payment_total, COUNT(*) as payment_count')
            ->groupBy('course_revisions.category_id');

        return Category::query()
            ->joinSub($totals, 'sales', 'categories.id', '=', 'sales.category_id')
            ->select('categories.id', 'categories.name', 'sales.payment_total', 'sales.payment_count')
            ->orderByDesc('sales.payment_total')
            ->orderBy('categories.id');
    }

    /**
     * @return array{labels: list<string>, periods: list<array{from: string, until: string}>, payments: list<float>, adjustments: list<float>, refunds: list<float>}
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

        $refundPeriod = str_replace('payments.succeeded_at', 'payments.reconciled_at', $paymentPeriodExpression);
        $refundsByPeriod = $this->externalRefunds($start, $end)
            ->selectRaw("{$refundPeriod} as period, SUM(payments.amount) as total")
            ->groupBy('period')->pluck('total', 'period');

        if ($paymentsByPeriod->isEmpty() && $adjustmentsByPeriod->isEmpty() && $refundsByPeriod->isEmpty()) {
            return [
                'labels' => [],
                'periods' => [],
                'payments' => [],
                'adjustments' => [],
                'refunds' => [],
            ];
        }

        $labels = [];
        $periods = [];
        $paymentAmounts = [];
        $adjustmentAmounts = [];
        $refundAmounts = [];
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
            $refundAmounts[] = (float) ($refundsByPeriod[$key] ?? 0);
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
            'refunds' => $refundAmounts,
        ];
    }

    public function detailRows(Carbon $start, Carbon $end, string $type): QueryBuilder
    {
        $payments = $this->verifiedSales($start, $end)
            ->select('orders.id as order_id', 'orders.order_number', 'orders.course_title', 'payments.provider_transaction_id', 'payments.amount')
            ->selectRaw("CONCAT('payment-', payments.id) as `key`, 'payment' as kind, payments.succeeded_at as occurred_at, NULL as reason");
        $adjustments = $this->verifiedAdjustments($start, $end)
            ->join('revenue_allocations', 'revenue_allocations.id', '=', 'financial_adjustments.allocation_id')
            ->join('payments', 'payments.id', '=', 'revenue_allocations.payment_id')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->select('orders.id as order_id', 'orders.order_number', 'orders.course_title', 'payments.provider_transaction_id', 'financial_adjustments.basis_delta as amount')
            ->selectRaw("CONCAT('adjustment-', financial_adjustments.id) as `key`, financial_adjustments.kind, financial_adjustments.effective_at as occurred_at, financial_adjustments.reason")
            ->toBase();

        $refunds = $this->externalRefunds($start, $end)
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->select('orders.id as order_id', 'orders.order_number', 'orders.course_title', 'payments.provider_transaction_id', 'payments.amount')
            ->selectRaw("CONCAT('refund-', payments.id) as `key`, 'external_refund' as kind, payments.reconciled_at as occurred_at, payments.reconciliation_reference as reason")
            ->toBase();

        $rows = match ($type) {
            'payments' => $payments,
            'refunds' => $refunds,
            'adjustments' => $adjustments,
            default => $payments->unionAll($adjustments)->unionAll($refunds),
        };

        return $rows->orderByDesc('occurred_at')->orderBy('key');
    }

    private function externalRefunds(Carbon $start, Carbon $end): Builder
    {
        return Payment::query()->externalRefunds()
            ->whereBetween('payments.reconciled_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')]);
    }

    private function verifiedPayments(Carbon $start, Carbon $end): Builder
    {
        return Payment::query()
            ->verifiedSettlement()
            ->whereBetween('payments.succeeded_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')]);
    }

    private function verifiedSales(Carbon $start, Carbon $end): QueryBuilder
    {
        return $this->verifiedPayments($start, $end)
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->toBase();
    }

    private function verifiedAdjustments(Carbon $start, Carbon $end): Builder
    {
        return FinancialAdjustment::query()
            ->revenueAdjustments()
            ->whereBetween('financial_adjustments.effective_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')]);
    }
}
