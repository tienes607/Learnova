<?php

namespace App\Services;

use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PayoutItem;
use App\Models\RevenueAllocation;
use App\Models\User;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Builder;

class InstructorRevenueSummary
{
    public function environment(): string
    {
        return Payment::revenueEnvironment();
    }

    public function withBalances(Builder $users): Builder
    {
        $environment = $this->environment();
        $asOf = now()->format('Y-m-d H:i:s.u');
        $allocations = $this->allocations($asOf)->whereColumn('instructor_id', 'users.id');
        $eligible = $this->allocations($asOf, eligible: true)->whereColumn('instructor_id', 'users.id');
        $adjustments = FinancialAdjustment::query()->where('effective_at', '<=', $asOf);
        $payouts = Payout::query()
            ->whereColumn('instructor_id', 'users.id')
            ->where('environment', $environment);
        $mislinkedAllocations = RevenueAllocation::query()
            ->join('payments', 'payments.id', '=', 'revenue_allocations.payment_id')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.environment', $environment)
            ->where('revenue_allocations.recognized_at', '<=', $asOf)
            ->where(fn (Builder $query): Builder => $query
                ->whereColumn('revenue_allocations.instructor_id', '<>', 'orders.instructor_id')
                ->orWhereColumn('revenue_allocations.basis_amount', '<>', 'payments.amount')
                ->orWhereColumn('payments.amount', '<>', 'orders.amount'))
            ->selectRaw('1')
            ->limit(1);

        return $users->addSelect([
            'eligible_commitments' => PayoutItem::query()
                ->whereHas('allocation', fn (Builder $query): Builder => $query->mergeConstraintsFrom($eligible))
                ->whereHas('payout', fn (Builder $query): Builder => $query->where('environment', $environment)
                    ->whereColumn('instructor_id', 'users.id')->whereIn('status', [...Payout::OPEN_STATUSES, 'succeeded']))
                ->selectRaw('SUM(amount)'),
            'earned_allocations' => (clone $allocations)->selectRaw('SUM(instructor_amount)'),
            'earned_adjustments' => (clone $adjustments)->whereHas('allocation', fn (Builder $query): Builder => $query->mergeConstraintsFrom($allocations))->selectRaw('SUM(instructor_delta)'),
            'eligible_allocations' => (clone $eligible)->selectRaw('SUM(instructor_amount)'),
            'eligible_adjustments' => (clone $adjustments)->whereHas('allocation', fn (Builder $query): Builder => $query->mergeConstraintsFrom($eligible))->selectRaw('SUM(instructor_delta)'),
            'paid_payouts' => (clone $payouts)->where('status', 'succeeded')->selectRaw('SUM(amount)'),
            'open_payouts' => (clone $payouts)->whereIn('status', Payout::OPEN_STATUSES)->selectRaw('SUM(amount)'),
            'has_mislinked_allocation' => (clone $mislinkedAllocations)->whereColumn('revenue_allocations.instructor_id', 'users.id'),
            'has_mislinked_order' => $mislinkedAllocations->whereColumn('orders.instructor_id', 'users.id'),
        ]);
    }

    public function eligibleAllocations(): Builder
    {
        return $this->allocations(now()->format('Y-m-d H:i:s.u'), eligible: true);
    }

    public function withPayoutStatus(Builder $users): Builder
    {
        $balances = $this->withBalances($users)->withExists('demoWallet');

        return User::query()->fromSub($balances, 'users')->select('users.*')
            ->selectRaw("
                CASE
                    WHEN has_mislinked_allocation OR has_mislinked_order THEN 'requires_review'
                    WHEN payouts_blocked OR status <> ? OR NOT EXISTS (
                        SELECT 1 FROM role_permissions
                        WHERE role_permissions.role = users.role AND permission = 'payouts.receive'
                    ) THEN 'restricted'
                    WHEN COALESCE(earned_allocations, 0) + COALESCE(earned_adjustments, 0)
                        <= COALESCE(paid_payouts, 0) + COALESCE(open_payouts, 0)
                        OR COALESCE(eligible_allocations, 0) + COALESCE(eligible_adjustments, 0)
                        <= COALESCE(eligible_commitments, 0) THEN 'awaiting_balance'
                    WHEN payout_account IS NULL AND NOT (? AND demo_wallet_exists) THEN 'awaiting_account'
                    ELSE 'payable'
                END AS payout_status
            ", [User::STATUS_ACTIVE, $this->environment() === 'sandbox']);
    }

    /**
     * @return array{earned: ?string, paid: ?string, remaining: ?string, available: ?string, pending_payout: ?string, reservations_covered: bool, payouts_blocked: bool, requires_review: bool}
     */
    public function calculate(User $instructor): array
    {
        return $this->fromBalances($this->withBalances(User::query())->findOrFail($instructor->getKey()));
    }

    /**
     * @return array{earned: ?string, paid: ?string, remaining: ?string, available: ?string, pending_payout: ?string, reservations_covered: bool, payouts_blocked: bool, requires_review: bool}
     */
    public function fromBalances(User $instructor): array
    {
        if ($instructor->has_mislinked_allocation || $instructor->has_mislinked_order) {
            return [
                'earned' => null,
                'paid' => null,
                'remaining' => null,
                'available' => null,
                'pending_payout' => null,
                'reservations_covered' => false,
                'payouts_blocked' => $instructor->payouts_blocked,
                'requires_review' => true,
            ];
        }

        $paid = BigInteger::of($instructor->paid_payouts ?? 0);
        $pending = BigInteger::of($instructor->open_payouts ?? 0);
        $earned = BigInteger::of($instructor->earned_allocations ?? 0)->plus($instructor->earned_adjustments ?? 0);
        $remaining = $earned->minus($paid);
        $eligible = BigInteger::of($instructor->eligible_allocations ?? 0)
            ->plus($instructor->eligible_adjustments ?? 0)
            ->minus($instructor->eligible_commitments ?? 0);
        $unreserved = BigInteger::min($remaining->minus($pending), $eligible);

        return [
            'earned' => (string) $earned,
            'paid' => (string) $paid,
            'remaining' => (string) $remaining,
            'available' => (string) BigInteger::max(0, $unreserved),
            'pending_payout' => (string) $pending,
            'reservations_covered' => ! $unreserved->isNegative(),
            'payouts_blocked' => $instructor->payouts_blocked,
            'requires_review' => false,
        ];
    }

    public function formatAmount(?string $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) BigInteger::of($amount)).' ₫';
    }

    /** @return Builder<RevenueAllocation> */
    public function allocations(string $asOf, bool $eligible = false): Builder
    {
        return RevenueAllocation::query()
            ->where('recognized_at', '<=', $asOf)
            ->when($eligible, fn (Builder $query): Builder => $query->whereNull('disputed_at')->where('eligible_at', '<=', $asOf))
            ->whereHas('payment', fn (Builder $query): Builder => $query
                ->where('environment', $this->environment())
                ->where('status', 'succeeded')
                ->whereNotNull('verified_at')
                ->whereColumn('payments.amount', 'revenue_allocations.basis_amount')
                ->whereHas('order', fn (Builder $orders): Builder => $orders
                    ->whereColumn('orders.settled_payment_id', 'payments.id')
                    ->whereColumn('orders.amount', 'payments.amount')
                    ->whereColumn('orders.instructor_id', 'revenue_allocations.instructor_id'))
                ->when($eligible, fn (Builder $payments): Builder => $payments->where('reconciliation_status', '!=', 'required')));
    }
}
