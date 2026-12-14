<?php

namespace App\Filament\Support;

use App\Models\Payment;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentDisplayStatus: string implements HasColor, HasLabel
{
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public static function forPayment(Payment $payment, ?int $settledPaymentId = null): self
    {
        if (! $payment->hasVerifiedGatewayResult()) {
            return self::Processing;
        }

        if ($payment->reconciliation_outcome === Payment::EXTERNAL_REFUND) {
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
