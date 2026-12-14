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
use App\VnpayAcknowledgement;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ApplyVnpayNotification
{
    public function __construct(private VnpayGateway $gateway, private ApplyVnpayPayout $payouts) {}

    /** @param array<string, string> $fields */
    public function handle(array $fields, string $rawQuery): VnpayAcknowledgement
    {
        if (! $this->gateway->hasCredentials()) {
            return VnpayAcknowledgement::InvalidRequest;
        }

        ksort($fields, SORT_STRING);
        $account = [
            'provider' => 'vnpay',
            'environment' => VnpayGateway::ENVIRONMENT,
            'merchant_account' => $this->gateway->merchantAccount(),
        ];

        $notification = PaymentNotification::unguarded(fn (): PaymentNotification => PaymentNotification::query()->firstOrCreate([
            ...$account,
            'delivery_key' => hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)),
        ], [
            'source' => 'ipn',
            'payload' => $fields,
            'payload_hash' => hash('sha256', $rawQuery),
            'received_at' => now(),
        ]));

        return DB::transaction(function () use ($notification, $account, $fields): VnpayAcknowledgement {
            $notification = PaymentNotification::query()->lockForUpdate()->findOrFail($notification->getKey());

            if ($notification->processing_status === 'applied') {
                return VnpayAcknowledgement::AlreadyConfirmed;
            }

            if ($fields['vnp_TmnCode'] !== $account['merchant_account'] || ! $this->gateway->verifyNotification($fields)) {
                return $this->reject($notification, VnpayAcknowledgement::InvalidSignature, 'Invalid terminal code or signature.');
            }

            $code = $fields['vnp_ResponseCode'];
            $status = match ($fields['vnp_TransactionStatus']) {
                '00' => $code === '00' ? 'succeeded' : 'unknown',
                '02' => $code === '00' ? 'unknown' : 'failed',
                '01' => 'processing',
                default => 'unknown',
            };
            if (preg_match('/\APAYOUT[0-9A-HJKMNP-TV-Z]{26}\z/', $fields['vnp_TxnRef'])) {
                $result = $this->payouts->handle($notification, $fields, $status);
                if (! in_array($result, [VnpayAcknowledgement::Confirmed, VnpayAcknowledgement::AlreadyConfirmed], true)) {
                    return $this->reject($notification, $result, 'Payout: '.$result->name);
                }
                $this->markApplied($notification);

                return $result;
            }

            $payment = Payment::query()->where($account)->where('provider_order_id', $fields['vnp_TxnRef'])->first();
            if ($payment === null) {
                return $this->reject($notification, VnpayAcknowledgement::OrderNotFound, 'Unknown transaction reference.');
            }

            $order = $payment->order()->firstOrFail();
            User::withTrashed()->lockForUpdate()->findOrFail($order->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $notification->payment_id = $payment->getKey();

            if ($payment->amount !== $order->amount || str_replace('.', '', $payment->amount) !== $fields['vnp_Amount']
                || $payment->currency !== $order->currency || ($fields['vnp_CurrCode'] ?? 'VND') !== $payment->currency) {
                return $this->reject($notification, VnpayAcknowledgement::InvalidAmount, 'Amount or currency mismatch.');
            }

            $transactionId = ltrim($fields['vnp_TransactionNo'], '0');

            if ($status === 'succeeded' && ($transactionId === ''
                || ($payment->provider_transaction_id !== null && $payment->provider_transaction_id !== $transactionId)
                || Payment::query()->where($account)->where('provider_transaction_id', $transactionId)
                    ->whereKeyNot($payment->getKey())->lockForUpdate()->first(['id']) !== null)) {
                return $this->reject($notification, VnpayAcknowledgement::InvalidRequest, 'Missing or conflicting transaction number.');
            }

            $alreadyConfirmed = $payment->status === 'succeeded'
                || ($payment->status === 'failed' && $payment->verified_at !== null && $status !== 'succeeded');
            if (! $alreadyConfirmed) {
                $this->applyResult($order, $payment, $status, $code, $transactionId, $notification->received_at);
            }

            $this->markApplied($notification);

            return $alreadyConfirmed ? VnpayAcknowledgement::AlreadyConfirmed : VnpayAcknowledgement::Confirmed;
        }, attempts: 3);
    }

    private function markApplied(PaymentNotification $notification): void
    {
        $notification->forceFill([
            'verification_status' => 'valid',
            'processing_status' => 'applied',
            'error_reason' => null,
            'processed_at' => now(),
        ])->save();
    }

    private function reject(PaymentNotification $notification, VnpayAcknowledgement $code, string $reason): VnpayAcknowledgement
    {
        $notification->forceFill([
            'verification_status' => $code === VnpayAcknowledgement::InvalidSignature ? 'invalid' : 'valid',
            'processing_status' => 'rejected',
            'error_reason' => $reason,
            'processed_at' => now(),
        ])->save();

        return $code;
    }

    private function applyResult(Order $order, Payment $payment, string $status, string $resultCode, string $transactionId, CarbonInterface $receivedAt): void
    {
        $verifiedAt = now();
        $order->expireIfDue($receivedAt);

        $payment->forceFill([
            'status' => $status,
            'result_code' => $resultCode,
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

        (new RevenueAllocation)->forceFill([
            'payment_id' => $payment->getKey(),
            'instructor_id' => $order->instructor_id,
            'policy_id' => $policy->getKey(),
            'basis_amount' => $payment->amount,
            'instructor_rate' => $policy->instructor_rate,
            ...RevenueSplit::calculate($payment->amount, $policy->instructor_rate),
            'currency' => $payment->currency,
            'recognized_at' => $verifiedAt,
            'eligible_at' => $verifiedAt->toImmutable()->addDays($policy->waiting_period_days),
        ])->save();
    }
}
