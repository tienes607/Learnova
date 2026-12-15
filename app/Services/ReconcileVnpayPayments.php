<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Payout;
use App\VnpayAcknowledgement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class ReconcileVnpayPayments
{
    public function __construct(private VnpayGateway $gateway, private ApplyVnpayNotification $notifications) {}

    public function check(Payment|Payout $transaction): bool
    {
        $key = 'vnpay:check:'.$transaction->getTable().':'.$transaction->getKey();
        if (! $this->gateway->canQuery($transaction) || ! Cache::add($key, true, 60)) {
            return false;
        }

        return $this->query($transaction);
    }

    /** @return array{checked: int, confirmed: int} */
    public function handle(?string $orderNumber): array
    {
        $payments = Payment::query()->where('provider', 'vnpay')
            ->where('environment', VnpayGateway::ENVIRONMENT)->where('merchant_account', $this->gateway->merchantAccount())
            ->whereIn('status', ['pending', 'processing', 'unknown'])->whereNotNull('pay_url')
            ->where('reconciliation_status', '!=', 'resolved');

        if ($orderNumber !== null) {
            $payments->whereHas('order', fn (Builder $order): Builder => $order->where('order_number', $orderNumber));
        } else {
            $payments->where('created_at', '<=', now()->subMinutes(2))
                ->where(fn (Builder $due): Builder => $due->whereNull('next_reconcile_at')
                    ->orWhere(fn (Builder $retry): Builder => $retry->where('next_reconcile_at', '<=', now())
                        ->where('created_at', '>=', now()->subDay())))
                ->limit(12);
        }

        $checked = 0;
        $confirmed = 0;
        foreach ($payments->orderBy('next_reconcile_at')->orderBy('id')->get() as $payment) {
            $claimed = Payment::query()->whereKey($payment->id)->where('status', $payment->status)
                ->where('next_reconcile_at', $payment->next_reconcile_at?->format($payment->getDateFormat()))
                ->update(['next_reconcile_at' => now()->addMinutes(10)->format($payment->getDateFormat())]);
            if ($claimed === 0) {
                continue;
            }

            $checked++;
            if ($this->query($payment)) {
                $confirmed++;
            }
        }

        if ($orderNumber === null) {
            $payouts = Payout::query()->where('method', Payout::VNPAY_SANDBOX)
                ->where('environment', VnpayGateway::ENVIRONMENT)->where('channel_account', $this->gateway->merchantAccount())
                ->whereIn('status', ['processing', 'unknown'])->whereNotNull('vnpay_checkout_url')
                ->whereBetween('approved_at', [now()->subDay(), now()->subMinutes(2)])
                ->lazyById(50)
                ->filter(fn (Payout $payout): bool => Cache::add('vnpay:payout:scheduled:'.$payout->id, true, 600))
                ->take(3);

            foreach ($payouts as $payout) {
                $checked++;
                if ($this->query($payout)) {
                    $confirmed++;
                }
            }
        }

        return ['checked' => $checked, 'confirmed' => $confirmed];
    }

    private function query(Payment|Payout $transaction): bool
    {
        $fields = $this->gateway->queryPayment($transaction);
        if ($fields === null || $fields['vnp_ResponseCode'] !== '00'
            || ! in_array($fields['vnp_TransactionStatus'], ['00', '02'], true)) {
            return false;
        }

        return in_array($this->notifications->handleQuery($transaction, $fields), [
            VnpayAcknowledgement::Confirmed, VnpayAcknowledgement::AlreadyConfirmed,
        ], true);
    }
}
