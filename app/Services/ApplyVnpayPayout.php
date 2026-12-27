<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\Payout;
use App\VnpayAcknowledgement;
use DomainException;
use Illuminate\Support\Facades\DB;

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
                $this->holdLateSuccess($payout, $notification, $transactionId);

                return VnpayAcknowledgement::InvalidRequest;
            }

            return VnpayAcknowledgement::AlreadyConfirmed;
        }
        if ($status === 'succeeded') {
            if ($notification->source !== 'query' && $payout->status === 'unknown'
                && $payout->auditLogs()->where('action', 'payout.late_success')->exists()) {
                return VnpayAcknowledgement::InvalidRequest;
            }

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

    private function holdLateSuccess(Payout $payout, PaymentNotification $notification, string $transactionId): void
    {
        $payout->instructor()->lockForUpdate()->firstOrFail();
        $previousStatus = $payout->status;
        $previousReason = $payout->failure_reason;
        $payout->forceFill([
            'status' => 'unknown',
            'external_reference' => $transactionId,
            'failure_reason' => 'Cần đối soát vì VNPAY báo thành công sau khi lệnh đã đóng. Tiền đang được giữ. Kiểm tra kết quả với VNPAY trước khi ghi có vào ví.',
        ])->saveOrFail();

        DB::table('admin_alert_reads')->where('kind', 'payout')->where('alert_id', $payout->id)->delete();
        (new AuditLog)->forceFill([
            'action' => 'payout.late_success',
            'idempotency_key' => 'payout.late_success-'.$payout->id,
            'subject_user_id' => $payout->instructor_id,
            'payout_id' => $payout->id,
            'notification_id' => $notification->id,
            'from_status' => $previousStatus,
            'to_status' => $payout->status,
            'reason' => $payout->failure_reason,
            'before_data' => ['failure_reason' => $previousReason],
            'correlation_key' => $transactionId,
            'occurred_at' => now(),
        ])->saveOrFail();
    }
}
