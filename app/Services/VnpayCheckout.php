<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class VnpayCheckout
{
    public function __construct(private VnpayGateway $gateway) {}

    public function canStart(Order $order): bool
    {
        return $this->paymentOptions($order)['canPay'];
    }

    /** @return array{canPay: bool, gatewayReady: bool, courseAvailable: bool, otherOrderNumber: ?string} */
    public function paymentOptions(Order $order): array
    {
        return $this->evaluateCheckout($order, $order->buyer, $this->currentAttempt($order));
    }

    public function start(Order $order, string $ipAddress): ?string
    {
        $order->expireIfDue(now());

        return DB::transaction(function () use ($order, $ipAddress): ?string {
            $buyer = User::query()->lockForUpdate()->find($order->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            $order->setRelation('course', $order->course()->sharedLock()->first());
            $payment = $this->currentAttempt($order);
            if (! $this->evaluateCheckout($order, $buyer, $payment)['canPay']) {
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
                    'environment' => Payment::revenueEnvironment(),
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
        return $order->payments()->blockingRetry()->latest('id')->first();
    }

    private function otherOrderWithCharge(Order $order): ?string
    {
        return Order::query()
            ->where('user_id', $order->user_id)
            ->where('course_id', $order->course_id)
            ->whereKeyNot($order->getKey())
            ->whereHas('payments', fn (Builder $payments): Builder => $payments->blockingRetry())
            ->latest('id')->value('order_number');
    }

    /** @return array{canPay: bool, gatewayReady: bool, courseAvailable: bool, otherOrderNumber: ?string} */
    private function evaluateCheckout(Order $order, ?User $buyer, ?Payment $payment): array
    {
        $configurationError = $this->gateway->checkoutConfigurationError();
        if ($configurationError !== null && $order->status === 'pending') {
            Log::warning('VNPAY checkout unavailable.', ['reason' => $configurationError]);
        }

        $gatewayReady = $configurationError === null;
        $courseAvailable = $order->course?->isPubliclyAvailable() ?? false;
        $eligible = $gatewayReady
            && VnpayGateway::supportsAmount($order->amount)
            && $this->isPayable($order)
            && $courseAvailable
            && $buyer?->hasPermission('orders.pay-own')
            && ($payment === null || $this->canContinueAttempt($payment));

        $otherOrderNumber = $eligible && $payment?->pay_url === null
            ? $this->otherOrderWithCharge($order)
            : null;

        return [
            'gatewayReady' => $gatewayReady,
            'courseAvailable' => $courseAvailable,
            'otherOrderNumber' => $otherOrderNumber,
            'canPay' => $eligible && $otherOrderNumber === null
                && ! Enrollment::query()->where('user_id', $order->user_id)->where('course_id', $order->course_id)->has('grant')->exists(),
        ];
    }

    private function isPayable(Order $order): bool
    {
        return $order->status === 'pending' && $order->expires_at > now();
    }

    private function canContinueAttempt(Payment $payment): bool
    {
        return $payment->provider === 'vnpay'
            && $payment->environment === Payment::revenueEnvironment()
            && $payment->merchant_account === $this->gateway->merchantAccount()
            && in_array($payment->status, ['pending', 'processing', 'unknown'], true)
            && $payment->verified_at === null
            && ($payment->pay_url === null || $this->gateway->isHostedPaymentUrl($payment->pay_url));
    }
}
