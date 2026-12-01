<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\RevenueAllocation;
use App\Models\RevenuePolicy;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ApplyMomoNotification
{
    public function __construct(private MomoGateway $gateway) {}

    /** @param array<string, int|string> $fields */
    public function handle(array $fields, string $rawPayload): bool
    {
        abort_unless($this->gateway->hasCredentials(), 503);

        ksort($fields, SORT_STRING);

        $account = [
            'provider' => 'momo',
            'environment' => MomoGateway::ENVIRONMENT,
            'merchant_account' => $this->gateway->merchantAccount(),
        ];

        $notification = PaymentNotification::unguarded(fn (): PaymentNotification => PaymentNotification::query()->firstOrCreate([
            ...$account,
            'delivery_key' => hash('sha256', json_encode(array_map(strval(...), $fields), JSON_THROW_ON_ERROR)),
        ], [
            'source' => 'ipn',
            'payload' => json_decode($rawPayload, true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING),
            'payload_hash' => hash('sha256', $rawPayload),
            'received_at' => now(),
        ]));

        return DB::transaction(function () use ($notification, $account, $fields): bool {
            $notification = PaymentNotification::query()->lockForUpdate()->findOrFail($notification->getKey());

            if ($notification->processing_status !== 'pending') {
                return $notification->processing_status === 'applied';
            }

            if ($fields['partnerCode'] !== $account['merchant_account'] || ! $this->gateway->verifyNotification($fields)) {
                return $this->reject($notification, 'Invalid MoMo partner code or signature.', 'invalid');
            }

            $payment = Payment::query()->where($account)
                ->where('provider_order_id', $fields['orderId'])
                ->where('request_id', $fields['requestId'])
                ->first();

            if ($payment === null) {
                return $this->reject($notification, 'MoMo order or request did not match a payment.');
            }

            $order = $payment->order()->firstOrFail();
            User::withTrashed()->lockForUpdate()->findOrFail($order->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $notification->payment_id = $payment->getKey();

            if ($payment->amount !== $order->amount || $payment->amount !== $fields['amount'].'.00'
                || $payment->currency !== $order->currency) {
                return $this->reject($notification, 'MoMo amount did not match the payment and order.');
            }

            $resultCode = (int) $fields['resultCode'];
            $transactionId = (string) (int) $fields['transId'];

            if ($resultCode === 0 && ($transactionId === '0'
                || ($payment->provider_transaction_id !== null && $payment->provider_transaction_id !== $transactionId)
                || Payment::query()->where($account)->where('provider_transaction_id', $transactionId)
                    ->whereKeyNot($payment->getKey())->lockForUpdate()->first(['id']) !== null)) {
                return $this->reject($notification, 'MoMo transaction ID was missing or belonged to a different transaction.');
            }

            $this->applyResult($order, $payment, $resultCode, $transactionId, $notification->received_at);

            $notification->forceFill([
                'verification_status' => 'valid',
                'processing_status' => 'applied',
                'processed_at' => now(),
            ])->save();

            return true;
        }, attempts: 3);
    }

    private function reject(PaymentNotification $notification, string $reason, string $verification = 'valid'): bool
    {
        $notification->forceFill([
            'verification_status' => $verification,
            'processing_status' => 'rejected',
            'error_reason' => $reason,
            'processed_at' => now(),
        ])->save();

        return false;
    }

    private function applyResult(Order $order, Payment $payment, int $resultCode, string $transactionId, CarbonInterface $receivedAt): void
    {
        if ($payment->status === 'succeeded'
            || ($payment->status === 'failed' && $payment->verified_at !== null && $resultCode !== 0)) {
            return;
        }

        $verifiedAt = now();
        $order->expireIfDue($receivedAt);
        $status = match ($resultCode) {
            0 => 'succeeded',
            1000, 7000, 7002, 9000 => 'processing',
            1001, 1002, 1003, 1004, 1005, 1006, 1007, 1017, 1026, 4001, 4002, 4100 => 'failed',
            default => 'unknown',
        };

        $payment->forceFill([
            'status' => $status,
            'result_code' => (string) $resultCode,
            'verified_at' => $verifiedAt,
            'verification_source' => 'ipn',
        ]);

        if ($status === 'succeeded') {
            $payment->forceFill([
                'provider_transaction_id' => $transactionId,
                'succeeded_at' => $verifiedAt,
            ])->save();

            $this->settleOrder($order, $payment, $verifiedAt);

            return;
        }

        $payment->save();
    }

    private function settleOrder(Order $order, Payment $payment, CarbonInterface $verifiedAt): void
    {
        if ($order->status !== 'pending') {
            $payment->forceFill(['reconciliation_status' => 'required'])->save();

            return;
        }

        $enrollment = Enrollment::query()->where('user_id', $order->user_id)
            ->where('course_id', $order->course_id)->lockForUpdate()->first() ?? new Enrollment;

        if ($enrollment->exists && $enrollment->grant()->lockForUpdate()->first(['id']) !== null) {
            $payment->forceFill(['reconciliation_status' => 'required'])->save();

            return;
        }

        if (! $enrollment->exists) {
            $enrollment->forceFill([
                'user_id' => $order->user_id,
                'course_id' => $order->course_id,
                'enrolled_at' => $verifiedAt,
            ])->save();
        }

        (new EnrollmentGrant)->forceFill([
            'enrollment_id' => $enrollment->getKey(),
            'payment_id' => $payment->getKey(),
            'source' => 'paid',
            'source_key' => 'payment-'.$payment->getKey(),
            'granted_at' => $verifiedAt,
            'granted_revision_id' => $order->purchased_revision_id,
        ])->save();

        $order->forceFill([
            'status' => 'paid',
            'settled_payment_id' => $payment->getKey(),
            'paid_at' => $verifiedAt,
        ])->save();

        $this->allocateRevenue($order, $payment, $verifiedAt);
    }

    private function allocateRevenue(Order $order, Payment $payment, CarbonInterface $verifiedAt): void
    {
        $timestamp = $verifiedAt->format('Y-m-d H:i:s.u');
        $policy = RevenuePolicy::query()
            ->where('effective_from', '<=', $timestamp)
            ->where(fn (Builder $query): Builder => $query->whereNull('effective_to')->orWhere('effective_to', '>', $timestamp))
            ->latest('effective_from')->latest('version')->sharedLock()->first();

        if ($policy === null) {
            $payment->forceFill(['reconciliation_status' => 'required'])->save();

            return;
        }

        $basis = BigDecimal::of($payment->amount);
        $share = $basis->multipliedBy($policy->instructor_rate);
        $instructorAmount = $share->toScale(0, RoundingMode::HALF_UP);

        (new RevenueAllocation)->forceFill([
            'payment_id' => $payment->getKey(),
            'instructor_id' => $order->instructor_id,
            'policy_id' => $policy->getKey(),
            'basis_amount' => (string) $basis,
            'instructor_rate' => $policy->instructor_rate,
            'instructor_amount' => (string) $instructorAmount,
            'platform_amount' => (string) $basis->minus($instructorAmount),
            'rounding_delta' => (string) $instructorAmount->minus($share)->toScale(6),
            'currency' => $payment->currency,
            'recognized_at' => $verifiedAt,
            'eligible_at' => $verifiedAt->toImmutable()->addDays($policy->waiting_period_days),
        ])->save();
    }
}
