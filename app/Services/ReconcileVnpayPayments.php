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
        $payments = Payment::query()->awaitingVnpayResult()
            ->where('environment', Payment::revenueEnvironment())->where('merchant_account', $this->gateway->merchantAccount());

        if ($orderNumber !== null) {
            $payments->whereHas('order', fn (Builder $order): Builder => $order->where('order_number', $orderNumber));
        } else {
            $payments->where('created_at', '<=', now()->subMinutes(2))
                ->where(fn (Builder $due): Builder => $due->whereNull('next_reconcile_at')
                    ->orWhere(fn (Builder $retry): Builder => $retry->where('next_reconcile_at', '<=', now())
                        ->where('created_at', '>=', now()->subHours(Payment::VNPAY_RETRY_HOURS))))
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

        if ($orderNumber === null && Payment::usesSandbox()) {
            $payouts = Payout::query()->where('method', Payout::VNPAY_SANDBOX)
                ->where('environment', 'sandbox')->where('channel_account', $this->gateway->merchantAccount())
                ->whereIn('status', ['processing', 'unknown'])->whereNotNull('vnpay_checkout_url')
                ->whereBetween('approved_at', [now()->subHours(Payment::VNPAY_RETRY_HOURS), now()->subMinutes(2)])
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
        $issue = match (true) {
            $fields === null => 'Không nhận được phản hồi hợp lệ. Kiểm tra kết nối và cấu hình tra cứu.',
            $fields['vnp_ResponseCode'] !== '00' => 'VNPAY chưa trả kết quả tra cứu.',
            ! in_array($fields['vnp_TransactionStatus'], ['00', '02'], true) => 'VNPAY chưa xác nhận kết quả cuối cùng.',
            ! in_array($this->notifications->handleQuery($transaction, $fields), [
                VnpayAcknowledgement::Confirmed, VnpayAcknowledgement::AlreadyConfirmed,
            ], true) => 'Không xác minh được dữ liệu phản hồi. Cần đối chiếu chứng từ.',
            default => null,
        };
        $query = $transaction->newQuery()->whereKey($transaction->getKey());
        if ($issue !== null) {
            $query->whereIn('status', ['pending', 'processing', 'unknown']);
        }
        $query->update(['last_vnpay_check_at' => now(), 'vnpay_check_issue' => $issue]);

        return $issue === null;
    }
}
