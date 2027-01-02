<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ManageLearningAccess
{
    public function setRevoked(User $actor, Enrollment $record, bool $revoke, string $reason): void
    {
        DB::transaction(function () use ($actor, $record, $revoke, $reason): void {
            $admin = User::query()->sharedLock()->findOrFail($actor->id);
            $enrollment = Enrollment::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($admin)->authorize('manageAccess', $enrollment);
            $grant = $enrollment->grant()->lockForUpdate()->first();
            if (! $grant || ($grant->revoked_at !== null) === $revoke) {
                throw new DomainException('Quyền học đã thay đổi hoặc chưa được cấp. Vui lòng tải lại.');
            }

            $reason = $this->reason($reason);
            $before = $grant->only(['revoked_at', 'revoked_by', 'revocation_reason']);
            $grant->forceFill([
                'revoked_at' => $revoke ? now() : null,
                'revoked_by' => $revoke ? $admin->id : null,
                'revocation_reason' => $revoke ? $reason : null,
            ])->saveOrFail();
            $grant->auditLogs()->forceCreate([
                'actor_id' => $admin->id, 'subject_user_id' => $enrollment->user_id,
                'enrollment_id' => $enrollment->id, 'course_id' => $enrollment->course_id,
                'payment_id' => $grant->payment_id, 'reason' => $reason,
                'action' => $revoke ? 'grant.revoked' : 'grant.restored',
                'from_status' => $revoke ? 'active' : 'revoked', 'to_status' => $revoke ? 'revoked' : 'active',
                'before_data' => $before, 'after_data' => $grant->only(array_keys($before)),
                'idempotency_key' => 'grant-'.Str::uuid(), 'occurred_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function setBlocked(User $actor, Course $record, bool $block, string $reason): void
    {
        DB::transaction(function () use ($actor, $record, $block, $reason): void {
            $admin = User::query()->sharedLock()->findOrFail($actor->id);
            $course = Course::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($admin)->authorize('update', $course);
            if (($course->blocked_at !== null) === $block) {
                throw new DomainException('Trạng thái khóa học đã thay đổi. Vui lòng tải lại.');
            }

            $reason = $this->reason($reason);
            $before = $course->only(['blocked_at', 'blocked_by', 'block_reason']);
            $course->forceFill([
                'blocked_at' => $block ? now() : null,
                'blocked_by' => $block ? $admin->id : null,
                'block_reason' => $block ? $reason : null,
            ])->saveOrFail();
            $course->auditLogs()->forceCreate([
                'actor_id' => $admin->id, 'reason' => $reason,
                'action' => $block ? 'course.blocked' : 'course.unblocked',
                'from_status' => $block ? 'open' : 'blocked', 'to_status' => $block ? 'blocked' : 'open',
                'before_data' => $before, 'after_data' => $course->only(array_keys($before)),
                'idempotency_key' => 'course-access-'.Str::uuid(), 'occurred_at' => now(),
            ]);
        }, attempts: 3);
    }

    private function reason(string $reason): string
    {
        $reason = Str::trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new DomainException('Vui lòng nhập lý do từ 1 đến 1.000 ký tự.');
        }

        return $reason;
    }
}
