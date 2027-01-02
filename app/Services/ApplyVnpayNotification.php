<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\Payout;
use App\Models\User;
use App\VnpayAcknowledgement;
use Illuminate\Support\Facades\DB;

class ApplyVnpayNotification
{
    public function __construct(
        private VnpayGateway $gateway,
        private ApplyVnpayPayout $payouts,
        private SettlePurchase $purchases,
    ) {}

    /** @param array<string, string> $fields */
    public function handle(array $fields, string $rawQuery): VnpayAcknowledgement
    {
        return $this->apply($fields, $rawQuery, 'ipn');
    }

    /** @param array<string, string> $fields */
    public function handleQuery(Payment|Payout $transaction, array $fields): VnpayAcknowledgement
    {
        $reference = $transaction instanceof Payout ? $transaction->vnpayReference() : $transaction->provider_order_id;
        if (! $this->gateway->canQuery($transaction) || $reference !== $fields['vnp_TxnRef']) {
            return VnpayAcknowledgement::InvalidRequest;
        }

        return $this->apply($fields, json_encode($fields, JSON_THROW_ON_ERROR), 'query');
    }

    /** @param array<string, string> $fields */
    private function apply(array $fields, string $rawPayload, string $source): VnpayAcknowledgement
    {
        if (! $this->gateway->hasCredentials()) {
            return VnpayAcknowledgement::InvalidRequest;
        }

        $account = [
            'provider' => 'vnpay',
            'environment' => Payment::revenueEnvironment(),
            'merchant_account' => $this->gateway->merchantAccount(),
        ];

        $notification = PaymentNotification::unguarded(fn (): PaymentNotification => PaymentNotification::query()->firstOrCreate([
            ...$account,
            'delivery_key' => $this->gateway->deliveryKey($fields),
        ], [
            'source' => $source,
            'payload' => $fields,
            'payload_hash' => hash('sha256', $rawPayload),
            'received_at' => now(),
        ]));

        return DB::transaction(function () use ($notification, $account, $fields, $source): VnpayAcknowledgement {
            $notification = PaymentNotification::query()->lockForUpdate()->findOrFail($notification->getKey());

            if ($notification->processing_status === 'applied') {
                return VnpayAcknowledgement::AlreadyConfirmed;
            }

            $isQuery = $source === 'query';
            $validSignature = $isQuery ? $this->gateway->verifyQueryResponse($fields) : $this->gateway->verifyNotification($fields);
            if ($fields['vnp_TmnCode'] !== $account['merchant_account'] || ! $validSignature) {
                return $this->reject($notification, VnpayAcknowledgement::InvalidSignature, 'Invalid terminal code or signature.');
            }

            $code = $fields['vnp_ResponseCode'];
            $status = match ($fields['vnp_TransactionStatus']) {
                '00' => $code === '00' ? 'succeeded' : 'unknown',
                '02' => $isQuery || $code !== '00' ? 'failed' : 'unknown',
                '01' => 'processing',
                default => 'unknown',
            };
            if ($isQuery && ($code !== '00' || ! in_array($status, ['succeeded', 'failed'], true)
                || ! in_array($fields['vnp_Command'], ['', 'querydr'], true) || $fields['vnp_TransactionType'] !== '01'
                || ! preg_match('/\A[A-Za-z0-9-]{1,36}\z/', $fields['vnp_ResponseId'])
                || ! preg_match('/\A[0-9]{1,15}\z/', $fields['vnp_TransactionNo']))) {
                return $this->reject($notification, VnpayAcknowledgement::InvalidRequest, 'Query did not confirm a payment result.');
            }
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
                || ($payment->status === 'failed' && $payment->hasVerifiedGatewayResult() && $status !== 'succeeded');
            if (! $alreadyConfirmed) {
                if ($status === 'succeeded') {
                    $paidAt = $this->gateway->paymentDate($fields['vnp_PayDate'] ?? null);
                    if ($paidAt === null) {
                        return $this->reject($notification, VnpayAcknowledgement::InvalidRequest, 'Missing or invalid payment date.');
                    }

                    $payment->provider_paid_at = $paidAt;
                }

                $this->applyResult($order, $payment, $status, $transactionId, $notification);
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

    private function applyResult(Order $order, Payment $payment, string $status, string $transactionId, PaymentNotification $notification): void
    {
        $verifiedAt = now();
        $order->expireIfDue($notification->received_at);

        $payment->forceFill([
            'status' => $status,
            'result_code' => $notification->payload['vnp_ResponseCode'],
            'verified_at' => $verifiedAt,
            'verification_source' => $notification->source,
        ]);

        if (in_array($status, ['succeeded', 'failed'], true)) {
            $payment->next_reconcile_at = null;
            $payment->vnpay_check_issue = null;
        }

        if ($status === 'succeeded') {
            $reopened = $payment->reconciliation_outcome === 'confirmed_failed';
            if ($reopened) {
                $payment->auditLogs()->forceCreate([
                    'action' => 'payment.late_success', 'order_id' => $order->id,
                    'idempotency_key' => 'payment-reopened-'.$payment->id, 'occurred_at' => $verifiedAt,
                    'from_status' => 'resolved', 'to_status' => 'required',
                    'evidence_key' => $payment->reconciliation_reference,
                ]);
                $payment->forceFill([
                    'reconciliation_status' => 'required', 'reconciled_by' => null, 'reconciled_at' => null,
                    'reconciliation_reference' => null, 'reconciliation_outcome' => null,
                ]);
            }
            $payment->forceFill([
                'provider_transaction_id' => $transactionId,
                'succeeded_at' => $verifiedAt,
            ])->save();

            if (! $reopened) {
                $this->purchases->fromVerifiedPayment($order, $payment, $verifiedAt);
            }

            return;
        }

        $payment->save();
    }
}
