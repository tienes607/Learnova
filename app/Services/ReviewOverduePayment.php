<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ReviewOverduePayment
{
    public function claim(User $actor, Payment $payment): void
    {
        DB::transaction(function () use ($actor, $payment): void {
            $this->authorize($actor);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->environment !== Payment::revenueEnvironment() || $payment->provider !== 'vnpay'
                || (! $payment->isOverdueForReview() && $payment->reconciliation_status !== 'required')) {
                throw new DomainException('Giao dịch không còn cần tiếp nhận.');
            }
            if ($payment->assigned_admin_id === $actor->id) {
                return;
            }
            $assignee = $payment->assignedAdmin;
            if ($assignee !== null && ! $assignee->trashed()
                && $assignee->hasPermission('orders.manage') && $assignee->hasPermission('revenue-policies.manage')) {
                throw new DomainException('Đã có quản trị viên phụ trách giao dịch.');
            }

            $payment->forceFill(['assigned_admin_id' => $actor->id])->save();
            $payment->auditLogs()->forceCreate([
                'actor_id' => $actor->id, 'action' => 'payment.claimed', 'order_id' => $payment->order_id,
                'idempotency_key' => 'payment-claim-'.Str::uuid(), 'occurred_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function confirmUncharged(User $actor, Payment $payment, string $reference, string $reason): void
    {
        $reference = trim($reference);
        $reason = trim($reason);
        if ($reference === '' || mb_strlen($reference) > 200 || $reason === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Cần mã chứng từ và lý do xác nhận chưa thu tiền.');
        }

        DB::transaction(function () use ($actor, $payment, $reference, $reason): void {
            $this->authorize($actor);
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = $order->payments()->lockForUpdate()->findOrFail($payment->id);
            if (! $payment->isOverdueForReview() || $payment->assigned_admin_id !== $actor->id
                || $order->settled_payment_id === $payment->id || $payment->provider_transaction_id !== null
                || $payment->amount !== $order->amount || $payment->currency !== $order->currency
                || $payment->grant()->exists() || $payment->allocation()->exists()) {
                throw new DomainException('Cần tiếp nhận và kiểm tra lại tình trạng giao dịch trước khi xác nhận.');
            }

            $order->expireIfDue(now());
            $payment->forceFill([
                'status' => 'failed', 'result_code' => null, 'verified_at' => now(), 'verification_source' => 'reconciliation',
                'reconciliation_status' => 'resolved', 'reconciled_by' => $actor->id, 'reconciled_at' => now(),
                'reconciliation_outcome' => 'confirmed_failed', 'reconciliation_reference' => $reference,
                'next_reconcile_at' => null, 'vnpay_check_issue' => null,
            ])->save();
            $payment->auditLogs()->forceCreate([
                'actor_id' => $actor->id, 'action' => 'payment.confirmed_failed', 'order_id' => $order->id,
                'idempotency_key' => 'payment-uncharged-'.$payment->id, 'occurred_at' => $payment->reconciled_at,
                'reason' => $reason, 'evidence_key' => $reference, 'from_status' => 'none', 'to_status' => 'resolved',
            ]);
            $order->notifyBuyer('Đã đối soát giao dịch', 'Giao dịch này không bị thu tiền. Bạn có thể kiểm tra đơn hàng trước khi mua lại.');
        }, attempts: 3);
    }

    private function authorize(User $actor): void
    {
        $actor = User::query()->sharedLock()->findOrFail($actor->id);
        Gate::forUser($actor)->authorize('viewAny', Order::class);
        Gate::forUser($actor)->authorize('create', RevenuePolicy::class);
    }
}
