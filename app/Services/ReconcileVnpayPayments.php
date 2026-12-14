<?php

namespace App\Services;

use App\Models\Payment;
use App\VnpayAcknowledgement;
use Illuminate\Database\Eloquent\Builder;

class ReconcileVnpayPayments
{
    public function __construct(private VnpayGateway $gateway, private ApplyVnpayNotification $notifications) {}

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
            $fields = $this->gateway->queryPayment($payment);
            if ($fields === null || $fields['vnp_ResponseCode'] !== '00'
                || ! in_array($fields['vnp_TransactionStatus'], ['00', '02'], true)) {
                continue;
            }

            $result = $this->notifications->handleQuery($payment, $fields);
            if (in_array($result, [VnpayAcknowledgement::Confirmed, VnpayAcknowledgement::AlreadyConfirmed], true)) {
                $confirmed++;
            }
        }

        return ['checked' => $checked, 'confirmed' => $confirmed];
    }
}
