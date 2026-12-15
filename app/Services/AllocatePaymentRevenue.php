<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RevenueAllocation;
use App\Models\RevenuePolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AllocatePaymentRevenue
{
    public function __construct(private readonly VnpayGateway $gateway) {}

    /** The caller holds the order and payment locks in the settlement transaction. */
    public function record(Order $order, Payment $payment): ?RevenueAllocation
    {
        if ($order->status !== 'paid' || $order->settled_payment_id !== $payment->id || $payment->order_id !== $order->id
            || $payment->provider !== 'vnpay' || $payment->status !== 'succeeded' || $payment->verified_at === null
            || $payment->amount !== $order->amount || $payment->currency !== $order->currency || $payment->provider_paid_at === null) {
            throw new DomainException('Giao dịch không đủ điều kiện phân bổ doanh thu.');
        }

        $timestamp = $payment->provider_paid_at->format('Y-m-d H:i:s.u');
        $policy = RevenuePolicy::query()
            ->where('effective_from', '<=', $timestamp)
            ->where(fn (Builder $query): Builder => $query->whereNull('effective_to')->orWhere('effective_to', '>', $timestamp))
            ->latest('effective_from')->latest('version')->sharedLock()->first();

        if ($policy === null) {
            return null;
        }

        return $payment->allocation()->forceCreate([
            'instructor_id' => $order->instructor_id,
            'policy_id' => $policy->getKey(),
            'basis_amount' => $payment->amount,
            'instructor_rate' => $policy->instructor_rate,
            ...RevenueSplit::forPolicy($payment->amount, $policy),
            'currency' => $payment->currency,
            'recognized_at' => $payment->verified_at,
            'eligible_at' => $payment->verified_at->addDays($policy->waiting_period_days),
        ]);
    }

    public function reconcile(User $actor, Payment $payment): RevenueAllocation
    {
        Gate::forUser($actor)->authorize('viewAny', Order::class);
        Gate::forUser($actor)->authorize('create', RevenuePolicy::class);

        return DB::transaction(function () use ($actor, $payment): RevenueAllocation {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($payment->environment !== Payment::revenueEnvironment() || $payment->reconciliation_status !== 'required'
                || ! $payment->hasVerifiedGatewayResult() || $payment->allocation()->lockForUpdate()->first(['id']) !== null) {
                throw new DomainException('Giao dịch không đủ điều kiện phân bổ doanh thu.');
            }

            $payment->provider_paid_at ??= $this->verifiedPaymentDate($payment);
            $allocation = $this->record($order, $payment);
            if ($allocation === null) {
                throw new DomainException('Chưa có chính sách hiệu lực tại thời điểm thanh toán.');
            }

            $reference = 'revenue-allocation-'.$allocation->id;
            $payment->forceFill([
                'reconciliation_status' => 'resolved',
                'reconciled_by' => $actor->id,
                'reconciled_at' => now(),
                'reconciliation_outcome' => 'settled',
                'reconciliation_reference' => $reference,
                'next_reconcile_at' => null,
            ])->save();
            (new AuditLog)->forceFill([
                'actor_id' => $actor->id,
                'action' => 'revenue.allocated',
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'policy_id' => $allocation->policy_id,
                'allocation_id' => $allocation->id,
                'idempotency_key' => $reference,
                'from_status' => 'required',
                'to_status' => 'resolved',
                'occurred_at' => $payment->reconciled_at,
            ])->save();

            return $allocation;
        }, attempts: 3);
    }

    public function verifiedPaymentDate(Payment $payment): CarbonImmutable
    {
        $source = $payment->verification_source === 'query' ? 'Truy vấn VNPAY' : 'IPN VNPAY';
        $notification = $payment->notifications()
            ->where('provider', 'vnpay')->where('environment', $payment->environment)
            ->where('merchant_account', $payment->merchant_account)
            ->where('source', $payment->verification_source)->where('verification_status', 'valid')->where('processing_status', 'applied')
            ->where('payload->vnp_ResponseCode', '00')->where('payload->vnp_TransactionStatus', '00')
            ->oldest('processed_at')->oldest('id')->first();
        $fields = $notification?->payload ?? [];
        if (! is_array($fields) || $this->gateway->deliveryKey($fields) !== $notification?->delivery_key
            || ($fields['vnp_TmnCode'] ?? null) !== $payment->merchant_account
            || ($fields['vnp_TxnRef'] ?? null) !== $payment->provider_order_id
            || ($fields['vnp_CurrCode'] ?? 'VND') !== $payment->currency
            || ltrim($fields['vnp_TransactionNo'] ?? '', '0') !== $payment->provider_transaction_id
            || ($fields['vnp_Amount'] ?? null) !== str_replace('.', '', $payment->amount)) {
            throw new DomainException($source.' đã lưu không khớp với giao dịch.');
        }

        return $this->gateway->paymentDate($fields['vnp_PayDate'] ?? null)
            ?? throw new DomainException('Không xác định được thời điểm thanh toán từ '.$source.' đã xác minh.');
    }
}
