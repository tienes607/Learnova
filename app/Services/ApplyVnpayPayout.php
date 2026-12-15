<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\Payout;
use App\VnpayAcknowledgement;
use DomainException;

class ApplyVnpayPayout
{
    public function __construct(private readonly ManageInstructorPayouts $payouts) {}

    /** @param array<string, string> $fields Verified provider notification fields. */
    public function handle(PaymentNotification $notification, array $fields, string $status): VnpayAcknowledgement
    {
        $payout = Payout::query()->where('method', Payout::VNPAY_SANDBOX)->where('environment', 'sandbox')
            ->where('channel_account', $fields['vnp_TmnCode'])
            ->where('payout_number', 'PAYOUT-'.substr($fields['vnp_TxnRef'], strlen('PAYOUT')))
            ->lockForUpdate()->first();
        if (! Payment::usesSandbox() || $payout === null) {
            return VnpayAcknowledgement::OrderNotFound;
        }
        $notification->payout_id = $payout->id;
        if (str_replace('.', '', $payout->amount) !== $fields['vnp_Amount'] || ($fields['vnp_CurrCode'] ?? 'VND') !== $payout->currency) {
            return VnpayAcknowledgement::InvalidAmount;
        }
        if ($payout->approved_at === null) {
            return VnpayAcknowledgement::InvalidRequest;
        }

        $transactionId = ltrim($fields['vnp_TransactionNo'], '0');
        if ($status === 'succeeded' && ($transactionId === ''
            || ($payout->external_reference !== null && $payout->external_reference !== $transactionId)
            || Payout::query()->where('environment', 'sandbox')->where('method', Payout::VNPAY_SANDBOX)
                ->where('channel_account', $payout->channel_account)->where('external_reference', $transactionId)
                ->whereKeyNot($payout->id)->lockForUpdate()->first(['id']) !== null)) {
            return VnpayAcknowledgement::InvalidRequest;
        }
        if ($payout->status === 'succeeded') {
            return VnpayAcknowledgement::AlreadyConfirmed;
        }
        if (! $payout->isOpen()) {
            if ($status === 'succeeded') {
                $payout->failure_reason = 'Cần đối soát: VNPAY báo thành công sau khi lệnh đã đóng. Mã giao dịch '.$transactionId;
                $payout->save();

                return VnpayAcknowledgement::InvalidRequest;
            }

            return VnpayAcknowledgement::AlreadyConfirmed;
        }
        if ($status === 'succeeded') {
            try {
                $this->payouts->settleVnpay($payout, $transactionId);
            } catch (DomainException $exception) {
                $payout->forceFill(['status' => 'unknown', 'external_reference' => $transactionId, 'failure_reason' => $exception->getMessage()])->save();

                return VnpayAcknowledgement::InvalidRequest;
            }
        } elseif ($payout->external_reference === null) {
            $payout->forceFill([
                'status' => $status,
                'failure_reason' => match ($status) {
                    'failed' => $notification->source === 'query'
                        ? 'VNPAY xác nhận giao dịch thất bại.'
                        : 'Thanh toán VNPAY thất bại (mã '.$fields['vnp_ResponseCode'].').',
                    'unknown' => 'Đang chờ VNPAY xác nhận kết quả cuối cùng.',
                    default => null,
                },
            ])->save();
        }

        return VnpayAcknowledgement::Confirmed;
    }
}
