<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VnpayCheckout
{
    public function __construct(private VnpayGateway $gateway) {}

    public function canStart(Order $order): bool
    {
        return $this->eligibleForCheckout($order, $order->buyer, $this->currentAttempt($order));
    }

    public function start(Order $order, string $ipAddress): ?string
    {
        $order->expireIfDue(now());

        return DB::transaction(function () use ($order, $ipAddress): ?string {
            $buyer = User::query()->lockForUpdate()->find($order->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            $payment = $this->currentAttempt($order);
            if (! $this->eligibleForCheckout($order, $buyer, $payment)) {
                return null;
            }

            if ($payment?->pay_url !== null) {
                return $payment->pay_url;
            }

            if ($payment === null) {
                $payment = new Payment;
                $payment->forceFill([
                    'order_id' => $order->getKey(),
                    'provider' => 'vnpay',
                    'environment' => VnpayGateway::ENVIRONMENT,
                    'merchant_account' => $this->gateway->merchantAccount(),
                    'request_id' => (string) Str::uuid(),
                    'provider_order_id' => (string) Str::ulid(),
                    'amount' => $order->amount,
                    'currency' => $order->currency,
                ]);
            }

            $payment->pay_url = $this->gateway->createPayment($order, $payment, $ipAddress);
            $payment->status = 'processing';
            $payment->save();

            return $payment->pay_url;
        }, attempts: 3);
    }

    private function currentAttempt(Order $order): ?Payment
    {
        return $order->payments()
            ->where(fn (Builder $query): Builder => $query->where('status', '!=', 'failed')->orWhereNull('verified_at'))
            ->latest('id')->first();
    }

    private function eligibleForCheckout(Order $order, ?User $buyer, ?Payment $payment): bool
    {
        return $this->gateway->canCreatePayment()
            && $order->amount >= 5_000 && $order->amount <= 1_000_000_000
            && $this->isPayable($order)
            && $buyer?->hasPermission('orders.pay-own')
            && ($payment === null || $this->canContinueAttempt($payment))
            && ! Enrollment::query()->where('user_id', $order->user_id)->where('course_id', $order->course_id)->has('grant')->exists();
    }

    private function isPayable(Order $order): bool
    {
        return $order->status === 'pending' && $order->expires_at > now();
    }

    private function canContinueAttempt(Payment $payment): bool
    {
        return $payment->provider === 'vnpay'
            && $payment->environment === VnpayGateway::ENVIRONMENT
            && $payment->merchant_account === $this->gateway->merchantAccount()
            && in_array($payment->status, ['pending', 'processing', 'unknown'], true)
            && $payment->verified_at === null
            && ($payment->pay_url === null || $this->gateway->isHostedPaymentUrl($payment->pay_url));
    }
}
