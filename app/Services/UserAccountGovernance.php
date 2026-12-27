<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class UserAccountGovernance
{
    public function __construct(private readonly InstructorRevenueSummary $revenue) {}

    /** @param array<string, mixed> $data */
    public function createAccount(User $actor, array $data, string $defaultRole): User
    {
        Gate::forUser($actor)->authorize('create', User::class);

        return DB::transaction(function () use ($actor, $data, $defaultRole): User {
            $user = new User(Arr::except($data, ['role', 'status']));
            $role = $data['role'] ?? $defaultRole;

            if ($role !== 'student') {
                Gate::forUser($actor)->authorize('changeRole', $user);
            }

            $user->forceFill(['role' => $role, 'status' => $data['status'] ?? 'active'])->saveOrFail();
            $this->recordAuditLog($actor, $user, 'user.role_assigned', afterData: ['role' => $role]);

            return $user;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateProfile(User $actor, User $target, array $data): User
    {
        return DB::transaction(function () use ($actor, $target, $data): User {
            $target = User::query()->lockForUpdate()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize('update', $target);
            $target->fill(Arr::except($data, ['role', 'status']))->save();

            if (isset($data['status']) && $target->status !== $data['status']) {
                match ($data['status']) {
                    'active' => $this->unlock($actor, $target),
                    'locked' => $this->lock($actor, $target),
                    default => throw new InvalidArgumentException('Trạng thái không hợp lệ.'),
                };
            }

            if (isset($data['role']) && $target->role !== $data['role'] && ! $target->is($actor)) {
                $this->changeRole($actor, $target, $data['role']);
            }

            return $target;
        });
    }

    public function lock(User $actor, User $target, ?string $reason = null): void
    {
        $this->changeStatus($actor, $target, 'locked', filled($reason) ? trim($reason) : null);
    }

    public function unlock(User $actor, User $target): void
    {
        $this->changeStatus($actor, $target, 'active');
    }

    private function changeStatus(User $actor, User $target, string $status, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('update', $target);

        $account = DB::transaction(function () use ($actor, $target, $status, $reason): User {
            $account = User::query()->lockForUpdate()->findOrFail($target->getKey());
            $fromStatus = $account->status;
            $locking = $status === 'locked';
            $account->status = $status;
            if ($locking) {
                $account->remember_token = null;
            }
            $account->save();

            if ($locking && Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $account->id)->delete();
            }

            $subject = $account->role === 'instructor' ? 'instructor' : 'user';
            $this->recordAuditLog(
                actor: $actor,
                target: $account,
                action: $subject.($locking ? '.locked' : '.unlocked'),
                fromStatus: $fromStatus,
                toStatus: $status,
                reason: $reason,
            );

            return $account;
        });

        $target->setRawAttributes($account->getAttributes(), sync: true);
    }

    public function changeRole(User $actor, User $target, string $newRole): void
    {
        Gate::forUser($actor)->authorize('changeRole', $target);

        if ($actor->id === $target->id) {
            throw new InvalidArgumentException('Admin không thể tự thay đổi vai trò của chính mình.');
        }

        if (! in_array($newRole, ['student', 'instructor', 'admin'], true)) {
            throw new InvalidArgumentException('Vai trò không hợp lệ.');
        }

        DB::transaction(function () use ($actor, $target, $newRole): void {
            $target = User::query()->lockForUpdate()->findOrFail($target->getKey());
            $oldRole = $target->role;
            if ($oldRole === $newRole) {
                throw new InvalidArgumentException('Vai trò mới phải khác vai trò hiện tại.');
            }

            if ($this->hasFinancialObligations($target)) {
                throw new InvalidArgumentException('Không thể đổi vai trò khi còn nghĩa vụ tài chính chưa xử lý.');
            }

            $target->forceFill([
                'role' => $newRole,
            ])->save();

            $this->recordAuditLog(
                actor: $actor,
                target: $target,
                action: 'user.role_changed',
                beforeData: ['role' => $oldRole],
                afterData: ['role' => $newRole],
            );
        });
    }

    private function hasFinancialObligations(User $user): bool
    {
        $environment = $this->revenue->environment();
        $hasUnresolvedPayment = Payment::query()
            ->where('environment', $environment)
            ->where(fn (Builder $payments): Builder => $payments->whereIn('status', ['pending', 'processing', 'unknown'])
                ->orWhere('reconciliation_status', 'required'))
            ->whereHas('order', fn (Builder $orders): Builder => $orders->where('user_id', $user->id)
                ->orWhere('instructor_id', $user->id))
            ->exists();

        if ($hasUnresolvedPayment || $user->revenueAllocations()->whereNotNull('disputed_at')
            ->whereRelation('payment', 'environment', $environment)->exists()) {
            return true;
        }

        $balance = $this->revenue->calculate($user);

        return $balance['requires_review'] || $balance['remaining'] !== '0' || $balance['pending_payout'] !== '0';
    }

    public function hasStudentDeletionConstraints(User $student): bool
    {
        return $student->orders()->exists()
            || $student->enrollments()->exists()
            || $student->reviewReports()->exists();
    }

    public function hasInstructorDeletionConstraints(User $instructor): bool
    {
        return $instructor->taughtCourses()
            ->whereNull('deleted_at')
            ->where(function ($query): void {
                $query->where('status', 'published')
                    ->orWhereHas('enrollments');
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>|null  $beforeData
     * @param  array<string, mixed>|null  $afterData
     */
    protected function recordAuditLog(
        User $actor,
        User $target,
        string $action,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $reason = null,
        ?array $beforeData = null,
        ?array $afterData = null,
    ): void {
        $now = now();

        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id,
            'subject_user_id' => $target->id,
            'action' => $action,
            'idempotency_key' => $action.'-'.$target->id.'-'.Str::uuid(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'before_data' => $beforeData !== null ? json_encode($beforeData, JSON_THROW_ON_ERROR) : null,
            'after_data' => $afterData !== null ? json_encode($afterData, JSON_THROW_ON_ERROR) : null,
            'occurred_at' => $now,
            'created_at' => $now,
        ]);
    }
}
