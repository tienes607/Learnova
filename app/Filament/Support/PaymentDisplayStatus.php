<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Models\Payment;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;

enum PaymentDisplayStatus: string implements HasColor, HasLabel
{
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public static function forOrder(Order $order): ?self
    {
        $payment = $order->settledPayment ?? $order->reconciliationPayment ?? $order->latestPayment;

        return $payment === null ? null : self::forPayment($payment, $order->settled_payment_id);
    }

    /** @param Builder<Order> $orders */
    public function filterOrders(Builder $orders): Builder
    {
        $reconciliation = Payment::query()->select('id')->whereColumn('order_id', 'orders.id')
            ->forReconciliationDisplay()->limit(1);
        $latest = Payment::query()->select('id')->whereColumn('order_id', 'orders.id')
            ->latest()->latest('id')->limit(1);

        return $orders->whereHas('payments', function (Builder $payments) use ($reconciliation, $latest): void {
            $payments->where(fn (Builder $query): Builder => $query->whereColumn('payments.id', 'orders.settled_payment_id')
                ->orWhere(fn (Builder $open): Builder => $open->whereNull('orders.settled_payment_id')
                    ->where(fn (Builder $attempt): Builder => $attempt->where('payments.id', $reconciliation)
                        ->orWhere(fn (Builder $recent): Builder => $recent->whereNotExists($reconciliation->toBase())
                            ->where('payments.id', $latest)))));

            $final = fn (Builder $query): Builder => $query->whereNotNull('verified_at')->whereNotNull('verification_source')
                ->withGatewayEvidence()->whereIn('payments.status', ['succeeded', 'failed'])
                ->where(fn (Builder $result): Builder => $result->where('reconciliation_status', '!=', 'required')
                    ->orWhere(fn (Builder $winner): Builder => $winner->whereNotNull('orders.settled_payment_id')
                        ->whereColumn('payments.id', 'orders.settled_payment_id')));
            if ($this === self::Processing) {
                $payments->whereNot($final);

                return;
            }
            $payments->where($final);
            if ($this === self::Refunded) {
                $payments->whereIn('reconciliation_outcome', Payment::EXTERNAL_REFUND_OUTCOMES);
            } else {
                $payments->where('payments.status', $this->value)
                    ->where(fn (Builder $result): Builder => $result->whereNull('reconciliation_outcome')
                        ->orWhereNotIn('reconciliation_outcome', Payment::EXTERNAL_REFUND_OUTCOMES));
            }
        });
    }

    public static function forPayment(Payment $payment, ?int $settledPaymentId = null): self
    {
        if (! $payment->hasVerifiedGatewayResult()) {
            return self::Processing;
        }

        if ($payment->wasRefundedExternally()) {
            return self::Refunded;
        }

        if ($payment->reconciliation_status === 'required' && $payment->id !== $settledPaymentId) {
            return self::Processing;
        }

        return self::tryFrom($payment->status) ?? self::Processing;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Processing => 'Đang xử lý',
            self::Succeeded => 'Thành công',
            self::Failed => 'Thất bại',
            self::Refunded => 'Đã hoàn tiền bên ngoài',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Processing => 'warning',
            self::Succeeded => 'success',
            self::Failed => 'danger',
            self::Refunded => 'gray',
        };
    }

    public static function verificationSourceLabel(string $source, string $provider): string
    {
        return match ($source) {
            'ipn' => strtoupper($provider).' IPN',
            'query' => 'Truy vấn '.strtoupper($provider),
            'reconciliation' => 'Đối soát',
            default => $source,
        };
    }

    public static function reconciliationStatusLabel(string $status): string
    {
        return match ($status) {
            'none' => 'Không yêu cầu',
            'required' => 'Cần đối soát',
            'resolved' => 'Đã đối soát',
            default => $status,
        };
    }
}
