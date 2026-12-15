<?php

use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\FinancialAdjustment;
use App\Models\PayoutItem;
use App\Models\Review;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('model persists and reloads a target', function (string $name): void {
    $fixture = modelFixture($name);
    $model = $fixture['root']->fresh();

    $this->assertModelExists($model);
    expect($model->created_at)->toBeInstanceOf(CarbonImmutable::class);
    expect($model->getKey())->toBe($fixture['root']->getKey());

})->with([
    'Category' => ['Category'],
    'User' => ['User'],
    'RevenuePolicy' => ['RevenuePolicy'],
    'Course' => ['Course'],
    'CourseRevision' => ['CourseRevision'],
    'Section' => ['Section'],
    'Lesson' => ['Lesson'],
    'LessonAsset' => ['LessonAsset'],
    'CourseSubmission' => ['CourseSubmission'],
    'Enrollment' => ['Enrollment'],
    'EnrollmentGrant' => ['EnrollmentGrant'],
    'LessonProgress' => ['LessonProgress'],
    'Review' => ['Review'],
    'ReviewReport' => ['ReviewReport'],
    'Order' => ['Order'],
    'Payment' => ['Payment'],
    'PaymentNotification' => ['PaymentNotification'],
    'RevenueAllocation' => ['RevenueAllocation'],
    'FinancialAdjustment' => ['FinancialAdjustment'],
    'Payout' => ['Payout'],
    'PayoutItem' => ['PayoutItem'],
    'AuditLog' => ['AuditLog'],
]);

test('model resolves a foreign key and its inverse', function (
    string $childClass,
    string $method,
    string $parentClass,
    string $inverse,
    string $foreignKey,
    string $inverseType,
): void {
    $child = modelFixture($childClass)['root'];
    $expectedKey = $child->getAttribute($foreignKey);
    $loaded = $child->fresh([$method]);
    expect($loaded->relationLoaded($method))->toBeTrue();
    $parent = $loaded->getRelation($method);

    if ($expectedKey === null) {
        expect($parent)->toBeNull();

        return;
    }

    expect($parent)->toBeInstanceOf('App\\Models\\'.$parentClass);
    expect((string) $parent->getKey())->toBe((string) $expectedKey);
    $parent->load($inverse);
    $reverse = $parent->getRelation($inverse);

    if ($inverseType === 'hasOne') {
        expect($reverse->is($child))->toBeTrue();
    } else {
        expect($reverse->contains(fn ($item): bool => $item->is($child)))->toBeTrue();
    }
})->with([
    'Category.parent' => ['Category', 'parent', 'Category', 'children', 'parent_id', 'hasMany'],
    'Course.instructor' => ['Course', 'instructor', 'User', 'taughtCourses', 'instructor_id', 'hasMany'],
    'Course.category' => ['Course', 'category', 'Category', 'courses', 'category_id', 'hasMany'],
    'Course.blockedBy' => ['Course', 'blockedBy', 'User', 'blockedCourses', 'blocked_by', 'hasMany'],
    'Course.publishedRevision' => ['Course', 'publishedRevision', 'CourseRevision', 'publishedCourse', 'published_revision_id', 'hasOne'],
    'Section.course' => ['Section', 'course', 'Course', 'sections', 'course_id', 'hasMany'],
    'Lesson.section' => ['Lesson', 'section', 'Section', 'lessons', 'section_id', 'hasMany'],
    'Lesson.course' => ['Lesson', 'course', 'Course', 'lessons', 'course_id', 'hasMany'],
    'LessonAsset.lesson' => ['LessonAsset', 'lesson', 'Lesson', 'assets', 'lesson_id', 'hasMany'],
    'CourseRevision.course' => ['CourseRevision', 'course', 'Course', 'revisions', 'course_id', 'hasMany'],
    'CourseRevision.category' => ['CourseRevision', 'category', 'Category', 'revisions', 'category_id', 'hasMany'],
    'CourseRevision.creator' => ['CourseRevision', 'creator', 'User', 'createdRevisions', 'created_by', 'hasMany'],
    'CourseSubmission.course' => ['CourseSubmission', 'course', 'Course', 'submissions', 'course_id', 'hasMany'],
    'CourseSubmission.revision' => ['CourseSubmission', 'revision', 'CourseRevision', 'submission', 'revision_id', 'hasOne'],
    'CourseSubmission.submitter' => ['CourseSubmission', 'submitter', 'User', 'submittedCourseSubmissions', 'submitted_by', 'hasMany'],
    'CourseSubmission.reviewer' => ['CourseSubmission', 'reviewer', 'User', 'reviewedCourseSubmissions', 'reviewed_by', 'hasMany'],
    'Order.buyer' => ['Order', 'buyer', 'User', 'orders', 'user_id', 'hasMany'],
    'Order.course' => ['Order', 'course', 'Course', 'orders', 'course_id', 'hasMany'],
    'Order.instructor' => ['Order', 'instructor', 'User', 'soldOrders', 'instructor_id', 'hasMany'],
    'Order.purchasedRevision' => ['Order', 'purchasedRevision', 'CourseRevision', 'orders', 'purchased_revision_id', 'hasMany'],
    'Order.settledPayment' => ['Order', 'settledPayment', 'Payment', 'settledOrder', 'settled_payment_id', 'hasOne'],
    'Payment.order' => ['Payment', 'order', 'Order', 'payments', 'order_id', 'hasMany'],
    'Payment.reconciler' => ['Payment', 'reconciler', 'User', 'reconciledPayments', 'reconciled_by', 'hasMany'],
    'PaymentNotification.payment' => ['PaymentNotification', 'payment', 'Payment', 'notifications', 'payment_id', 'hasMany'],
    'Enrollment.learner' => ['Enrollment', 'learner', 'User', 'enrollments', 'user_id', 'hasMany'],
    'Enrollment.course' => ['Enrollment', 'course', 'Course', 'enrollments', 'course_id', 'hasMany'],
    'EnrollmentGrant.enrollment' => ['EnrollmentGrant', 'enrollment', 'Enrollment', 'grant', 'enrollment_id', 'hasOne'],
    'EnrollmentGrant.payment' => ['EnrollmentGrant', 'payment', 'Payment', 'grant', 'payment_id', 'hasOne'],
    'EnrollmentGrant.grantedRevision' => ['EnrollmentGrant', 'grantedRevision', 'CourseRevision', 'grants', 'granted_revision_id', 'hasMany'],
    'EnrollmentGrant.revoker' => ['EnrollmentGrant', 'revoker', 'User', 'revokedGrants', 'revoked_by', 'hasMany'],
    'LessonProgress.enrollment' => ['LessonProgress', 'enrollment', 'Enrollment', 'progress', 'enrollment_id', 'hasMany'],
    'LessonProgress.lesson' => ['LessonProgress', 'lesson', 'Lesson', 'progress', 'lesson_id', 'hasMany'],
    'LessonProgress.lastRevision' => ['LessonProgress', 'lastRevision', 'CourseRevision', 'lastSeenProgress', 'last_revision_id', 'hasMany'],
    'LessonProgress.completedRevision' => ['LessonProgress', 'completedRevision', 'CourseRevision', 'completedProgress', 'completed_revision_id', 'hasMany'],
    'Review.enrollment' => ['Review', 'enrollment', 'Enrollment', 'review', 'enrollment_id', 'hasOne'],
    'ReviewReport.review' => ['ReviewReport', 'review', 'Review', 'reports', 'review_id', 'hasMany'],
    'ReviewReport.reporter' => ['ReviewReport', 'reporter', 'User', 'reviewReports', 'user_id', 'hasMany'],
    'ReviewReport.resolver' => ['ReviewReport', 'resolver', 'User', 'resolvedReviewReports', 'resolved_by', 'hasMany'],
    'RevenuePolicy.approver' => ['RevenuePolicy', 'approver', 'User', 'approvedRevenuePolicies', 'approved_by', 'hasMany'],
    'RevenueAllocation.payment' => ['RevenueAllocation', 'payment', 'Payment', 'allocation', 'payment_id', 'hasOne'],
    'RevenueAllocation.instructor' => ['RevenueAllocation', 'instructor', 'User', 'revenueAllocations', 'instructor_id', 'hasMany'],
    'RevenueAllocation.policy' => ['RevenueAllocation', 'policy', 'RevenuePolicy', 'allocations', 'policy_id', 'hasMany'],
    'FinancialAdjustment.allocation' => ['FinancialAdjustment', 'allocation', 'RevenueAllocation', 'adjustments', 'allocation_id', 'hasMany'],
    'FinancialAdjustment.reversedAdjustment' => ['FinancialAdjustment', 'reversedAdjustment', 'FinancialAdjustment', 'reversal', 'reverses_id', 'hasOne'],
    'FinancialAdjustment.approver' => ['FinancialAdjustment', 'approver', 'User', 'approvedAdjustments', 'approved_by', 'hasMany'],
    'Payout.instructor' => ['Payout', 'instructor', 'User', 'payouts', 'instructor_id', 'hasMany'],
    'Payout.creator' => ['Payout', 'creator', 'User', 'createdPayouts', 'created_by', 'hasMany'],
    'Payout.confirmer' => ['Payout', 'confirmer', 'User', 'confirmedPayouts', 'confirmed_by', 'hasMany'],
    'PayoutItem.payout' => ['PayoutItem', 'payout', 'Payout', 'items', 'payout_id', 'hasMany'],
    'PayoutItem.allocation' => ['PayoutItem', 'allocation', 'RevenueAllocation', 'payoutItems', 'allocation_id', 'hasMany'],
    'AuditLog.actor' => ['AuditLog', 'actor', 'User', 'performedAuditLogs', 'actor_id', 'hasMany'],
    'AuditLog.subjectUser' => ['AuditLog', 'subjectUser', 'User', 'subjectAuditLogs', 'subject_user_id', 'hasMany'],
    'AuditLog.category' => ['AuditLog', 'category', 'Category', 'auditLogs', 'category_id', 'hasMany'],
    'AuditLog.course' => ['AuditLog', 'course', 'Course', 'auditLogs', 'course_id', 'hasMany'],
    'AuditLog.revision' => ['AuditLog', 'revision', 'CourseRevision', 'auditLogs', 'revision_id', 'hasMany'],
    'AuditLog.submission' => ['AuditLog', 'submission', 'CourseSubmission', 'auditLogs', 'submission_id', 'hasMany'],
    'AuditLog.order' => ['AuditLog', 'order', 'Order', 'auditLogs', 'order_id', 'hasMany'],
    'AuditLog.payment' => ['AuditLog', 'payment', 'Payment', 'auditLogs', 'payment_id', 'hasMany'],
    'AuditLog.notification' => ['AuditLog', 'notification', 'PaymentNotification', 'auditLogs', 'notification_id', 'hasMany'],
    'AuditLog.enrollment' => ['AuditLog', 'enrollment', 'Enrollment', 'auditLogs', 'enrollment_id', 'hasMany'],
    'AuditLog.grant' => ['AuditLog', 'grant', 'EnrollmentGrant', 'auditLogs', 'grant_id', 'hasMany'],
    'AuditLog.lesson' => ['AuditLog', 'lesson', 'Lesson', 'auditLogs', 'lesson_id', 'hasMany'],
    'AuditLog.review' => ['AuditLog', 'review', 'Review', 'auditLogs', 'review_id', 'hasMany'],
    'AuditLog.report' => ['AuditLog', 'report', 'ReviewReport', 'auditLogs', 'report_id', 'hasMany'],
    'AuditLog.policy' => ['AuditLog', 'policy', 'RevenuePolicy', 'auditLogs', 'policy_id', 'hasMany'],
    'AuditLog.allocation' => ['AuditLog', 'allocation', 'RevenueAllocation', 'auditLogs', 'allocation_id', 'hasMany'],
    'AuditLog.adjustment' => ['AuditLog', 'adjustment', 'FinancialAdjustment', 'auditLogs', 'adjustment_id', 'hasMany'],
    'AuditLog.payout' => ['AuditLog', 'payout', 'Payout', 'auditLogs', 'payout_id', 'hasMany'],
]);

test('User normalizes email and protects password serialization', function (): void {
    $user = modelFixture('User')['root'];
    $user->email = '  MIXED@EXAMPLE.TEST  ';
    $user->saveOrFail();
    $user->refresh();

    expect($user->email)->toBe('mixed@example.test');
    expect(Hash::check('test-password-only', $user->password))->toBeTrue();
    expect(array_key_exists('password', $user->toArray()))->toBeFalse();
    expect(array_key_exists('remember_token', $user->toArray()))->toBeFalse();
});

test('Course reads its public revision without replacing draft metadata', function (): void {
    $fixture = modelFixture('CourseRevision');
    $revision = $fixture['root'];
    $course = $fixture['models']['Course'];
    $course->title = 'Draft mới chưa duyệt';
    $course->published_revision_id = $revision->id;
    $course->status = 'published';
    $course->published_at = '2026-11-18 00:00:00';
    $course->saveOrFail();
    $course = $course->fresh(['publishedRevision']);

    expect($course->title)->toBe('Draft mới chưa duyệt');
    expect($course->publishedRevision->title)->toBe('PHP căn bản');
    expect($revision->fresh(['publishedCourse'])->publishedCourse->is($course))->toBeTrue();
    expect($revision->content_snapshot)->toBe(['fixture' => true]);
});

test('Course effective price is an exact decimal string', function (): void {
    $course = modelFixture('Course')['root'];
    expect($course->effective_price)->toBe('0.00');
    $course->price = '100000.00';
    $course->sale_price = '80000.00';
    $course->saveOrFail();

    expect($course->fresh()->effective_price)->toBe('80000.00');
});

test('Lesson cannot be associated with a section from a different course', function (): void {
    $lesson = modelFixture('Lesson')['root'];
    $otherSection = modelFixture('Section')['root'];
    $lesson->section()->associate($otherSection);

    expect(fn () => $lesson->saveOrFail())->toThrow(QueryException::class);
});

test('EnrollmentGrant restores the same identity and retains existing progress', function (): void {
    $fixture = modelFixture('LessonProgress');
    $progress = $fixture['root'];
    $grant = $fixture['models']['EnrollmentGrant'];
    $admin = modelFixture('Admin')['root'];
    $id = $grant->id;
    $grant->revoked_at = '2026-11-18 01:00:00';
    $grant->revoked_by = $admin->id;
    $grant->revocation_reason = 'Test revoke';
    $grant->saveOrFail();
    expect($grant->fresh(['revoker'])->revoker->is($admin))->toBeTrue();

    $grant->revoked_at = null;
    $grant->revoked_by = null;
    $grant->revocation_reason = null;
    $grant->saveOrFail();

    expect($grant->fresh()->id)->toBe($id);
    expect($progress->fresh()->is_completed)->toBeTrue();
    expect($progress->fresh(['completedRevision'])->completedRevision->id)
        ->toBe($fixture['models']['CourseRevision']->id);
});

test('Review published scope preserves moderation when the author edits content', function (): void {
    $review = modelFixture('Review')['root'];
    $review->status = 'hidden';
    $review->saveOrFail();
    $review->update(['rating' => 4, 'comment' => 'Nội dung sửa']);

    expect($review->fresh()->status)->toBe('hidden');
    expect(Review::published()->whereKey($review->id)->exists())->toBeFalse();
});

test('Payment has one selected settlement distinct from its source order', function (): void {
    $fixture = modelFixture('RevenueAllocation');
    $payment = $fixture['models']['Payment']->fresh(['order', 'settledOrder']);

    expect($payment->settledOrder->is($payment->order))->toBeTrue();
    expect($payment->order->settledPayment->is($payment))->toBeTrue();
    expect($fixture['root']->gateway_fee_amount)->toBeNull();
    expect($fixture['root']->instructor_amount)->toBe('4.00');
    expect($fixture['root']->platform_amount)->toBe('1.00');
    expect($fixture['root']->rounding_delta)->toBe('0.500000');
});

test('PaymentNotification can match a payment without applying its payload', function (): void {
    $notification = modelFixture('PaymentNotification')['root'];
    $payment = modelFixture('Payment')['root'];
    $notification->payment()->associate($payment);
    $notification->saveOrFail();

    expect($notification->fresh(['payment'])->payment->is($payment))->toBeTrue();
    expect($notification->processing_status)->toBe('pending');
    expect($notification->payload)->toBe(['fixture' => true]);
    expect(array_key_exists('payload', $notification->toArray()))->toBeFalse();
});

test('FinancialAdjustment links a reversal to the original fact', function (): void {
    $original = modelFixture('FinancialAdjustment')['root'];
    $reversal = new FinancialAdjustment;
    $reversal->allocation_id = $original->allocation_id;
    $reversal->reverses_id = $original->id;
    $reversal->idempotency_key = (string) Str::uuid();
    $reversal->kind = 'reversal';
    $reversal->instructor_delta = '0.00';
    $reversal->platform_delta = '0.00';
    $reversal->basis_delta = '0.00';
    $reversal->gateway_fee_delta = '0.00';
    $reversal->reason = 'Reverse test zero-fee fact';
    $reversal->approved_by = $original->approved_by;
    $reversal->approved_at = '2026-11-18 01:00:00';
    $reversal->effective_at = '2026-11-18 01:00:00';
    $reversal->evidence_key = 'test/reversal';
    $reversal->evidence_hash = str_repeat('e', 64);
    $reversal->saveOrFail();

    expect($reversal->fresh(['reversedAdjustment'])->reversedAdjustment->is($original))->toBeTrue();
    expect($original->fresh(['reversal'])->reversal->is($reversal))->toBeTrue();
});

test('Payout encrypts its destination and hides it from serialization', function (): void {
    $payout = modelFixture('Payout')['root'];

    expect($payout->destination_snapshot)->toBe(['fixture' => true]);
    expect($payout->getRawOriginal('destination_snapshot'))->not->toBe('{"fixture":true}');
    expect(array_key_exists('destination_snapshot', $payout->toArray()))->toBeFalse();
});

test('PayoutItem allows two partial payouts without losing the allocation relation', function (): void {
    $fixture = modelFixture('PayoutItem');
    $first = $fixture['root'];
    $secondPayout = modelFixture('Payout')['root'];
    $secondPayout->instructor_id = $fixture['models']['Instructor']->id;
    $secondPayout->saveOrFail();
    $second = new PayoutItem;
    $second->payout_id = $secondPayout->id;
    $second->allocation_id = $first->allocation_id;
    $second->amount = '2.00';
    $second->saveOrFail();
    $allocation = $fixture['models']['RevenueAllocation']->fresh(['payoutItems']);

    expect($allocation->payoutItems->pluck('id')->sort()->values()->all())
        ->toBe(collect([$first->id, $second->id])->sort()->values()->all());
    expect($second->fresh(['payout'])->payout->is($secondPayout))->toBeTrue();
});

test('review lifecycle operations remain blocked until moderation transitions are approved', function (string $operation): void {
    $review = modelFixture('Review')['root'];

    expect(fn () => $review->{$operation}())->toThrow(LogicException::class);
    expect($review->fresh()->status)->toBe('published');
    expect($review->fresh()->deleted_at)->toBeNull();
})->with(['delete', 'restore', 'forceDelete']);

test('user supports the password reset notification contract', function (): void {
    Notification::fake();
    $user = modelFixture('User')['root'];
    $user->sendPasswordResetNotification('test-reset-token');

    Notification::assertSentTo($user, ResetPassword::class);
});

test('user role and financial fields cannot be assigned from profile input', function (): void {
    $user = modelFixture('User')['root'];
    $user->fill(['name' => 'Updated', 'role' => 'admin', 'status' => 'locked', 'payouts_blocked' => true]);
    $user->saveOrFail();

    expect($user->fresh()->name)->toBe('Updated');
    expect($user->fresh()->role)->toBe('student');
    expect($user->fresh()->status)->toBe('active');
    expect($user->fresh()->payouts_blocked)->toBeFalse();
});

test('financial and entitlement models reject untrusted mass assignment', function (string $name): void {
    $class = 'App\\Models\\'.$name;

    expect(fn () => (new $class)->fill(['id' => 999]))
        ->toThrow(MassAssignmentException::class);
})->with(['Order', 'Payment', 'Enrollment', 'EnrollmentGrant', 'RevenuePolicy', 'RevenueAllocation', 'FinancialAdjustment', 'Payout', 'PayoutItem', 'AuditLog']);

test('soft deleted users retain email ownership and historical course references', function (): void {
    $fixture = modelFixture('Course');
    $instructor = $fixture['models']['Instructor'];
    $course = $fixture['root'];
    $email = $instructor->email;
    $instructor->delete();

    expect($course->fresh(['instructor'])->instructor)->toBeNull();
    expect($course->instructor()->withTrashed()->first()->is($instructor))->toBeTrue();
    expect(fn () => User::create(['name' => 'Duplicate', 'email' => $email, 'password' => 'password']))
        ->toThrow(QueryException::class);
});

test('a paid grant follows the winning payment to the same enrollment', function (): void {
    $fixture = modelFixture('RevenueAllocation');
    $order = $fixture['models']['Order'];
    $payment = $fixture['models']['Payment'];
    $enrollment = new Enrollment;
    $enrollment->user_id = $order->user_id;
    $enrollment->course_id = $order->course_id;
    $enrollment->enrolled_at = '2026-11-18 00:00:00';
    $enrollment->saveOrFail();
    $grant = new EnrollmentGrant;
    $grant->enrollment()->associate($enrollment);
    $grant->payment()->associate($payment);
    $grant->source = 'paid';
    $grant->source_key = (string) Str::uuid();
    $grant->granted_at = '2026-11-18 00:00:00';
    $grant->granted_revision_id = $order->purchased_revision_id;
    $grant->saveOrFail();

    expect($grant->fresh(['payment'])->payment->is($payment))->toBeTrue();
    expect($payment->fresh(['grant'])->grant->is($grant))->toBeTrue();
    expect($enrollment->fresh(['grant'])->grant->is($grant))->toBeTrue();
});

test('optional administrator relationships resolve the actual actor', function (string $name, string $relation, string $inverse, array $changes): void {
    $model = modelFixture($name)['root'];
    $admin = modelFixture('Admin')['root'];
    if ($name === 'Payout') {
        $model->created_by = $admin->id;
    }
    foreach ($changes as $column => $value) {
        $model->setAttribute($column, $value);
    }
    $model->{$relation}()->associate($admin);
    $model->saveOrFail();

    expect($model->fresh([$relation])->getRelation($relation)->is($admin))->toBeTrue();
    expect($admin->{$inverse}()->whereKey($model->id)->exists())->toBeTrue();
})->with([
    'course blocker' => ['Course', 'blockedBy', 'blockedCourses', ['blocked_at' => '2026-11-18 01:00:00', 'block_reason' => 'Test']],
    'submission reviewer' => ['CourseSubmission', 'reviewer', 'reviewedCourseSubmissions', ['status' => 'approved', 'reviewed_at' => '2026-11-18 01:00:00']],
    'payment reconciler' => ['Payment', 'reconciler', 'reconciledPayments', ['reconciliation_status' => 'resolved', 'reconciled_at' => '2026-11-18 01:00:00', 'reconciliation_outcome' => 'no_change', 'reconciliation_reference' => 'test-case']],
    'report resolver' => ['ReviewReport', 'resolver', 'resolvedReviewReports', ['status' => 'resolved', 'resolved_at' => '2026-11-18 01:00:00', 'resolution' => 'Test resolution']],
    'payout confirmer' => ['Payout', 'confirmer', 'confirmedPayouts', ['approved_at' => '2026-11-18 01:00:00', 'confirmed_at' => '2026-11-18 01:00:00']],
]);

test('audit resolves each typed subject without polymorphic guesses', function (string $target, string $relation, string $inverse): void {
    $parent = modelFixture($target)['root'];
    $audit = modelFixture('AuditLog')['root'];
    $audit->{$relation}()->associate($parent);
    $audit->saveOrFail();

    expect($audit->fresh([$relation])->getRelation($relation)->is($parent))->toBeTrue();
    expect($parent->{$inverse}()->whereKey($audit->id)->exists())->toBeTrue();
})->with([
    'actor' => ['User', 'actor', 'performedAuditLogs'],
    'subjectUser' => ['User', 'subjectUser', 'subjectAuditLogs'],
    'category' => ['Category', 'category', 'auditLogs'],
    'course' => ['Course', 'course', 'auditLogs'],
    'revision' => ['CourseRevision', 'revision', 'auditLogs'],
    'submission' => ['CourseSubmission', 'submission', 'auditLogs'],
    'order' => ['Order', 'order', 'auditLogs'],
    'payment' => ['Payment', 'payment', 'auditLogs'],
    'notification' => ['PaymentNotification', 'notification', 'auditLogs'],
    'enrollment' => ['Enrollment', 'enrollment', 'auditLogs'],
    'grant' => ['EnrollmentGrant', 'grant', 'auditLogs'],
    'lesson' => ['Lesson', 'lesson', 'auditLogs'],
    'review' => ['Review', 'review', 'auditLogs'],
    'report' => ['ReviewReport', 'report', 'auditLogs'],
    'policy' => ['RevenuePolicy', 'policy', 'auditLogs'],
    'allocation' => ['RevenueAllocation', 'allocation', 'auditLogs'],
    'adjustment' => ['FinancialAdjustment', 'adjustment', 'auditLogs'],
    'payout' => ['Payout', 'payout', 'auditLogs'],
]);
