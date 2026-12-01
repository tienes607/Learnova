<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MomoCheckout
{
    public function __construct(private MomoGateway $gateway) {}

    public function start(Order $order): ?string
    {
        $order->expireIfDue(now());

        if (! $this->gateway->canCreatePayment() || $order->amount < 1_000 || $order->amount > 50_000_000) {
            return null;
        }

        $payment = DB::transaction(function () use ($order): ?Payment {
            $buyer = User::query()->lockForUpdate()->find($order->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if (! $buyer?->isActive() || $buyer->role !== 'student' || ! $this->isPayable($order)
                || Enrollment::query()->where('user_id', $order->user_id)->where('course_id', $order->course_id)->has('grant')->exists()) {
                return null;
            }

            $payment = $order->payments()
                ->where(fn (Builder $query): Builder => $query->where('status', '!=', 'failed')->orWhereNull('verified_at'))
                ->latest('id')->first();

            if ($payment !== null) {
                return $payment->provider === 'momo'
                    && $payment->environment === MomoGateway::ENVIRONMENT
                    && $payment->merchant_account === $this->gateway->merchantAccount()
                    && in_array($payment->status, ['pending', 'processing', 'unknown'], true)
                    ? $payment
                    : null;
            }

            // Persist the request identity before calling MoMo so a retry uses the same transaction.
            $payment = new Payment;
            $payment->forceFill([
                'order_id' => $order->getKey(),
                'provider' => 'momo',
                'environment' => MomoGateway::ENVIRONMENT,
                'merchant_account' => $this->gateway->merchantAccount(),
                'request_id' => (string) Str::uuid(),
                'provider_order_id' => 'LN-'.Str::uuid(),
                'amount' => $order->amount,
                'currency' => $order->currency,
                'status' => 'pending',
            ])->save();

            return $payment;
        }, attempts: 3);

        if ($payment === null) {
            return null;
        }

        if ($payment->pay_url !== null || ($payment->verified_at !== null && $payment->result_code !== '1000')) {
            return $this->resumableUrl($payment);
        }

        $payUrl = $this->gateway->createPayment($order, $payment);

        return DB::transaction(function () use ($order, $payment, $payUrl): ?string {
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($payment->pay_url === null && in_array($payment->status, ['pending', 'processing', 'unknown'], true)) {
                $payment->pay_url = $payUrl;

                if ($payment->verified_at === null) {
                    $payment->status = $payUrl === null ? 'unknown' : 'processing';
                }

                $payment->save();
            }

            return $this->isPayable($order) ? $this->resumableUrl($payment) : null;
        }, attempts: 3);
    }

    private function isPayable(Order $order): bool
    {
        return $order->status === 'pending' && $order->expires_at > now();
    }

    private function resumableUrl(Payment $payment): ?string
    {
        if (! in_array($payment->status, ['pending', 'processing', 'unknown'], true)
            || ! $this->gateway->isHostedPaymentUrl($payment->pay_url)
            || ($payment->verified_at !== null && $payment->result_code !== '1000')) {
            return null;
        }

        return $payment->pay_url;
    }
}
