<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ManageRevenueDisputes
{
    public function change(User $actor, RevenueAllocation $allocation, bool $hold, string $reason): void
    {
        DB::transaction(function () use ($actor, $allocation, $hold, $reason): void {
            $admin = User::query()->sharedLock()->findOrFail($actor->id);
            Gate::forUser($admin)->authorize('create', Payout::class);

            User::withTrashed()->lockForUpdate()->findOrFail($allocation->instructor_id);
            $record = RevenueAllocation::query()->where('instructor_id', $allocation->instructor_id)
                ->lockForUpdate()->findOrFail($allocation->id);
            if (($record->disputed_at !== null) === $hold || $record->payment->environment !== Payment::revenueEnvironment()) {
                throw new DomainException('Khoản thu đã thay đổi hoặc thuộc môi trường khác. Hãy tải lại trang.');
            }

            $reason = Str::trim($reason);
            if ($reason === '' || mb_strlen($reason) > 1000) {
                throw new DomainException('Nhập lý do từ 1 đến 1.000 ký tự.');
            }

            $now = now();
            $record->forceFill(['disputed_at' => $hold ? $now : null])->saveOrFail();
            (new AuditLog)->forceFill([
                'actor_id' => $admin->id,
                'allocation_id' => $record->id,
                'payment_id' => $record->payment_id,
                'action' => $hold ? 'revenue.disputed' : 'revenue.dispute_resolved',
                'reason' => $reason,
                'idempotency_key' => 'dispute-'.Str::uuid(),
                'occurred_at' => $now,
            ])->saveOrFail();
        }, attempts: 3);
    }
}
