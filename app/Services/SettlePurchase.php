<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SettlePurchase
{
    public function __construct(private readonly AllocatePaymentRevenue $revenue) {}

    /** The caller holds the buyer, order and payment locks. */
    public function fromVerifiedPayment(Order $order, Payment $payment, CarbonInterface $verifiedAt): void
    {
        if ($order->status !== 'pending' || ! $this->grantPurchase($order, $payment, $verifiedAt)) {
            $payment->forceFill(['reconciliation_status' => 'required'])->save();

            return;
        }

        if ($this->revenue->record($order, $payment) === null) {
            $payment->forceFill(['reconciliation_status' => 'required'])->save();
        }
        $order->notifyBuyer('Thanh toán thành công', 'Bạn đã được cấp quyền học.');
    }

    public function settleLatePayment(User $actor, Payment $payment): void
    {
        $this->resolvePayment($actor, $payment, null);
    }

    public function recordExternalRefund(User $actor, Payment $payment, string $reference): void
    {
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 200) {
            throw new DomainException('Vui lòng nhập mã tham chiếu hoàn tiền từ 1 đến 200 ký tự.');
        }

        $this->resolvePayment($actor, $payment, $reference);
    }

    private function resolvePayment(User $actor, Payment $payment, ?string $refundReference): void
    {
        DB::transaction(function () use ($actor, $payment, $refundReference): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->getKey());
            Gate::forUser($actor)->authorize('viewAny', Order::class);
            Gate::forUser($actor)->authorize('create', RevenuePolicy::class);

            $buyerId = $payment->order()->value('user_id');
            User::withTrashed()->lockForUpdate()->findOrFail($buyerId);
            $order = Order::query()->where('user_id', $buyerId)->lockForUpdate()->findOrFail($payment->order_id);
            $payment = $order->payments()->lockForUpdate()->findOrFail($payment->getKey());

            $eligible = $refundReference === null
                ? $payment->requiresLateReconciliation($order)
                : $payment->requiresExternalRefundReconciliation($order);

            if (! $eligible || $payment->grant()->exists() || $payment->allocation()->exists()) {
                throw new DomainException($refundReference === null
                    ? 'Giao dịch không đủ điều kiện đối soát đơn hết hạn.'
                    : 'Giao dịch không đủ điều kiện ghi nhận hoàn tiền.');
            }

            $paidAt = $this->revenue->verifiedPaymentDate($payment);
            if ($payment->provider_paid_at !== null && ! $payment->provider_paid_at->equalTo($paidAt)) {
                throw new DomainException('Thời điểm thanh toán không khớp với kết quả xác minh từ VNPAY.');
            }

            if ($refundReference !== null) {
                $outcome = $order->status === 'paid' ? Payment::DUPLICATE_EXTERNAL_REFUND : Payment::EXTERNAL_REFUND;
                $this->markRefunded($actor, $payment, $refundReference, $outcome);
                $order->notifyBuyer('Đã ghi nhận hoàn tiền', 'Khoản thanh toán này đã được hoàn bên ngoài Learnova.');

                return;
            }

            if (! $this->grantPurchase($order, $payment, now(), $actor)) {
                throw new DomainException('Học viên đã có quyền học khóa này. Vui lòng kiểm tra giao dịch trùng.');
            }

            $this->revenue->reconcile($actor, $payment);
        }, attempts: 3);
    }

    private function markRefunded(User $actor, Payment $payment, string $reference, string $outcome): void
    {
        $payment->forceFill([
            'reconciliation_status' => 'resolved',
            'reconciled_by' => $actor->id,
            'reconciled_at' => now(),
            'reconciliation_outcome' => $outcome,
            'reconciliation_reference' => $reference,
            'next_reconcile_at' => null,
        ])->save();

        (new AuditLog)->forceFill([
            'actor_id' => $actor->id,
            'action' => 'payment.refunded_external',
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'idempotency_key' => 'payment-refund-'.$payment->id,
            'from_status' => 'required',
            'to_status' => 'resolved',
            'evidence_key' => $reference,
            'occurred_at' => $payment->reconciled_at,
        ])->save();
    }

    private function grantPurchase(Order $order, Payment $payment, CarbonInterface $grantedAt, ?User $actor = null): bool
    {
        $enrollment = Enrollment::query()->where('user_id', $order->user_id)
            ->where('course_id', $order->course_id)->lockForUpdate()->first() ?? new Enrollment;

        if ($enrollment->exists && $enrollment->grant()->lockForUpdate()->first(['id']) !== null) {
            return false;
        }

        if (! $enrollment->exists) {
            $enrollment->forceFill([
                'user_id' => $order->user_id,
                'course_id' => $order->course_id,
                'enrolled_at' => $grantedAt,
            ])->save();
        }

        $previousStatus = $order->status;
        $grant = new EnrollmentGrant;
        $grant->forceFill([
            'enrollment_id' => $enrollment->getKey(),
            'payment_id' => $payment->getKey(),
            'source' => 'paid',
            'source_key' => 'payment-'.$payment->getKey(),
            'granted_at' => $grantedAt,
            'granted_revision_id' => $order->purchased_revision_id,
        ])->save();

        $order->forceFill([
            'status' => 'paid',
            'settled_payment_id' => $payment->getKey(),
            'paid_at' => $payment->succeeded_at,
        ])->save();

        $grant->auditLogs()->forceCreate([
            'actor_id' => $actor?->id, 'action' => 'enrollment.paid_granted', 'idempotency_key' => 'grant-payment-'.$payment->id,
            'subject_user_id' => $order->user_id, 'enrollment_id' => $enrollment->id,
            'course_id' => $order->course_id, 'revision_id' => $order->purchased_revision_id,
            'order_id' => $order->id, 'payment_id' => $payment->id, 'to_status' => 'active',
            'after_data' => ['source' => 'paid', 'granted_at' => $grantedAt], 'occurred_at' => $grantedAt,
        ]);
        $order->auditLogs()->forceCreate([
            'actor_id' => $actor?->id, 'from_status' => $previousStatus,
            'action' => 'payment.settled', 'idempotency_key' => 'settled-payment-'.$payment->id,
            'subject_user_id' => $order->user_id, 'payment_id' => $payment->id,
            'to_status' => 'paid', 'occurred_at' => $grantedAt,
        ]);

        return true;
    }
}
