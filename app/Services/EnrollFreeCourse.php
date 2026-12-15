<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EnrollFreeCourse
{
    public const string OUTCOME_ENROLLED = 'enrolled';

    public const string OUTCOME_ALREADY_ENROLLED = 'already_enrolled';

    public const string OUTCOME_REVOKED = 'revoked';

    public const string OUTCOME_UNAVAILABLE = 'unavailable';

    /**
     * Atomically enroll a learner into a published free course without creating an order or payment.
     *
     * @return array{outcome: string, enrollment: ?Enrollment}
     */
    public function handle(User $learner, Course $course): array
    {
        return DB::transaction(function () use ($learner, $course): array {
            // Lock buyer first, then shared-lock course to match CreateOrder/SettlePurchase lock ordering.
            $learner = User::query()->lockForUpdate()->find($learner->getKey());
            $course = Course::query()->sharedLock()->find($course->getKey());

            if ($learner === null || $course === null) {
                return ['outcome' => self::OUTCOME_UNAVAILABLE, 'enrollment' => null];
            }

            if ($course->currency !== 'VND' || ! $learner->can('enrollFree', $course)) {
                return ['outcome' => self::OUTCOME_UNAVAILABLE, 'enrollment' => null];
            }

            $revision = $course->publishedRevision()->first(['id', 'title']);
            if ($revision === null) {
                return ['outcome' => self::OUTCOME_UNAVAILABLE, 'enrollment' => null];
            }

            $enrollment = Enrollment::query()
                ->where('user_id', $learner->getKey())
                ->where('course_id', $course->getKey())
                ->lockForUpdate()
                ->first();

            if ($enrollment !== null) {
                $existingGrant = $enrollment->grant()->lockForUpdate()->first(['id', 'revoked_at']);

                if ($existingGrant !== null) {
                    if ($existingGrant->revoked_at !== null) {
                        return ['outcome' => self::OUTCOME_REVOKED, 'enrollment' => $enrollment];
                    }

                    return ['outcome' => self::OUTCOME_ALREADY_ENROLLED, 'enrollment' => $enrollment];
                }
            }

            $grantedAt = now()->toImmutable();

            if ($enrollment === null) {
                $enrollment = new Enrollment;
                $enrollment->forceFill([
                    'user_id' => $learner->getKey(),
                    'course_id' => $course->getKey(),
                    'enrolled_at' => $grantedAt,
                ])->save();
            }

            $grant = new EnrollmentGrant;
            $grant->forceFill([
                'enrollment_id' => $enrollment->getKey(),
                'payment_id' => null,
                'source' => 'free',
                'source_key' => 'free-enrollment-'.$enrollment->getKey(),
                'granted_at' => $grantedAt,
                'granted_revision_id' => $revision->getKey(),
            ])->save();

            (new AuditLog)->forceFill([
                'actor_id' => $learner->getKey(),
                'subject_user_id' => $learner->getKey(),
                'course_id' => $course->getKey(),
                'revision_id' => $revision->getKey(),
                'enrollment_id' => $enrollment->getKey(),
                'grant_id' => $grant->getKey(),
                'action' => 'enrollment.free_granted',
                'idempotency_key' => 'free-enrollment-grant-'.$grant->getKey(),
                'to_status' => 'active',
                'after_data' => [
                    'source' => 'free',
                    'course_title' => $revision->title,
                    'granted_revision_id' => $revision->getKey(),
                ],
                'occurred_at' => $grantedAt,
            ])->save();

            return ['outcome' => self::OUTCOME_ENROLLED, 'enrollment' => $enrollment];
        }, attempts: 3);
    }
}
