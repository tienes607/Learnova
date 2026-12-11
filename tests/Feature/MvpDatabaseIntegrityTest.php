<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

/** @return array<string, int|array<string, mixed>> */
function mvpSchemaFixture(): array
{
    $stamp = ['created_at' => '2026-11-17 12:00:00.000000', 'updated_at' => '2026-11-17 12:00:00.000000'];
    $user = fn (string $email, string $role): int => DB::table('users')->insertGetId($stamp + ['name' => $role, 'email' => $email, 'password' => 'hashed-test-password', 'role' => $role]);
    $learner = $user('learner@example.test', 'student');
    $instructor = $user('instructor@example.test', 'instructor');
    $admin = $user('admin@example.test', 'admin');
    $category = DB::table('categories')->insertGetId($stamp + ['name' => 'Programming', 'slug' => 'programming']);
    $course = DB::table('courses')->insertGetId($stamp + ['title' => 'PHP', 'slug' => 'php', 'category_id' => $category, 'instructor_id' => $instructor]);
    $revision = DB::table('course_revisions')->insertGetId(['created_at' => $stamp['created_at'], 'course_id' => $course, 'version_no' => 1, 'source_edit_version' => 1, 'title' => 'PHP', 'category_id' => $category, 'content_snapshot' => '{}', 'snapshot_hash' => str_repeat('a', 64), 'created_by' => $instructor]);
    $section = DB::table('sections')->insertGetId($stamp + ['course_id' => $course, 'title' => 'Intro', 'order_index' => 1]);
    $lesson = DB::table('lessons')->insertGetId($stamp + ['course_id' => $course, 'section_id' => $section, 'title' => 'First lesson', 'media_type' => 'text', 'order_index' => 1]);
    $enrollment = DB::table('enrollments')->insertGetId($stamp + ['user_id' => $learner, 'course_id' => $course, 'enrolled_at' => $stamp['created_at']]);
    $orderData = $stamp + ['user_id' => $learner, 'instructor_id' => $instructor, 'course_id' => $course, 'purchased_revision_id' => $revision, 'course_title' => 'PHP', 'order_number' => 'ORDER-1', 'checkout_key' => 'checkout-1', 'list_price' => 5, 'discount_amount' => 0, 'amount' => 5, 'expires_at' => '2026-11-17 13:00:00.000000'];
    $order = DB::table('orders')->insertGetId($orderData);
    $paymentData = $stamp + ['order_id' => $order, 'provider' => 'vnpay', 'environment' => 'sandbox', 'merchant_account' => 'merchant', 'request_id' => 'Request-A', 'provider_order_id' => 'Attempt-A', 'amount' => 5];
    $payment = DB::table('payments')->insertGetId($paymentData);
    $policy = DB::table('revenue_policies')->insertGetId(['version' => 1, 'effective_from' => $stamp['created_at'], 'instructor_rate' => '0.700000', 'basis_rule' => 'net_paid_before_gateway_fee', 'fee_bearer' => 'platform', 'fee_rule' => 'platform_absorbs_gateway_fee', 'rounding_rule' => 'half_up_instructor_remainder_platform', 'waiting_period_days' => 7, 'eligibility_basis' => 'payment_verified_at', 'approved_by' => $admin, 'approved_at' => $stamp['created_at'], 'created_at' => $stamp['created_at']]);

    return compact('stamp', 'learner', 'instructor', 'admin', 'category', 'course', 'revision', 'section', 'lesson', 'enrollment', 'order', 'orderData', 'payment', 'paymentData', 'policy');
}

/** @param array<string, mixed> $fixture @return array<string, mixed> */
function mvpAllocationData(array $fixture): array
{
    return ['payment_id' => $fixture['payment'], 'instructor_id' => $fixture['instructor'], 'policy_id' => $fixture['policy'], 'basis_amount' => 5, 'gateway_fee_amount' => null, 'instructor_rate' => '0.700000', 'instructor_amount' => 4, 'platform_amount' => 1, 'rounding_delta' => '0.500000', 'recognized_at' => '2026-11-17 12:00:00', 'eligible_at' => '2026-11-24 12:00:00', 'created_at' => '2026-11-17 12:00:00'];
}

test('free access can be revoked and restored on the same grant without deleting completion', function (): void {
    $f = mvpSchemaFixture();
    $grantData = $f['stamp'] + ['enrollment_id' => $f['enrollment'], 'source' => 'free', 'source_key' => 'free-1', 'granted_at' => $f['stamp']['created_at'], 'granted_revision_id' => $f['revision']];
    $grant = DB::table('enrollment_grants')->insertGetId($grantData);
    DB::table('lesson_progress')->insert($f['stamp'] + ['enrollment_id' => $f['enrollment'], 'lesson_id' => $f['lesson'], 'is_completed' => true, 'completed_at' => $f['stamp']['created_at'], 'completion_method' => 'manual', 'completed_revision_id' => $f['revision']]);
    DB::table('enrollment_grants')->where('id', $grant)->update(['revoked_at' => $f['stamp']['created_at'], 'revoked_by' => $f['admin'], 'revocation_reason' => 'Violation']);
    DB::table('enrollment_grants')->where('id', $grant)->update(['revoked_at' => null, 'revoked_by' => null, 'revocation_reason' => null]);
    expect(DB::table('enrollment_grants')->sole()->id)->toBe($grant);
    expect(DB::table('lesson_progress')->sole()->is_completed)->toBe(1);
    expect(fn () => DB::table('enrollment_grants')->insert($grantData))->toThrow(QueryException::class);
    expect(fn () => DB::table('lessons')->where('id', $f['lesson'])->delete())->toThrow(QueryException::class);
});

test('grant and progress reject invalid lifecycle data', function (string $table, array $attributes): void {
    $f = mvpSchemaFixture();
    $data = $table === 'enrollment_grants'
        ? $f['stamp'] + ['enrollment_id' => $f['enrollment'], 'source' => 'free', 'source_key' => 'free-1', 'granted_at' => $f['stamp']['created_at'], 'granted_revision_id' => $f['revision']]
        : $f['stamp'] + ['enrollment_id' => $f['enrollment'], 'lesson_id' => $f['lesson']];
    expect(fn () => DB::table($table)->insert(array_replace($data, $attributes)))->toThrow(QueryException::class);
})->with([
    'paid without payment' => ['enrollment_grants', ['source' => 'paid']],
    'incomplete revocation' => ['enrollment_grants', ['revoked_at' => '2026-11-17 12:00:00']],
    'automatic completion' => ['lesson_progress', ['is_completed' => 1, 'completion_method' => 'auto_video', 'completed_at' => '2026-11-17 12:00:00']],
]);

test('orders reject invalid money deadlines and settlement', function (array $changes): void {
    $f = mvpSchemaFixture();
    expect(fn () => DB::table('orders')->where('id', $f['order'])->update($changes))->toThrow(QueryException::class);
})->with([
    'wrong currency' => [['currency' => 'USD']],
    'fractional VND' => [['amount' => '4.50', 'discount_amount' => '0.50']],
    'inconsistent split' => [['amount' => 4]],
    'former half-hour deadline' => [['expires_at' => '2026-11-17 12:30:00']],
    'one microsecond before the deadline' => [['expires_at' => '2026-11-17 12:59:59.999999']],
    'one microsecond after the deadline' => [['expires_at' => '2026-11-17 13:00:00.000001']],
    'paid without settlement' => [['status' => 'paid']],
]);

test('payment identities are scoped unique and preserve opaque case', function (): void {
    $f = mvpSchemaFixture();
    expect(fn () => DB::table('payments')->insert($f['paymentData']))->toThrow(QueryException::class);
    DB::table('payments')->insert(array_replace($f['paymentData'], ['request_id' => 'request-a', 'provider_order_id' => 'attempt-a']));
    expect(DB::table('payments')->count())->toBe(2);
    $secondOrder = DB::table('orders')->insertGetId(array_replace($f['orderData'], ['order_number' => 'ORDER-2', 'checkout_key' => 'checkout-2']));
    expect(fn () => DB::table('orders')->where('id', $secondOrder)->update(['status' => 'paid', 'paid_at' => $f['stamp']['created_at'], 'settled_payment_id' => $f['payment']]))->toThrow(QueryException::class);
});

test('late payment reconciliation needs an actor time and outcome', function (): void {
    $f = mvpSchemaFixture();
    DB::table('orders')->where('id', $f['order'])->update(['status' => 'expired', 'expired_at' => '2026-11-17 13:00:00']);
    DB::table('payments')->where('id', $f['payment'])->update(['status' => 'succeeded', 'provider_transaction_id' => 'late-transaction', 'verified_at' => '2026-11-17 13:15:00', 'succeeded_at' => '2026-11-17 13:15:00', 'verification_source' => 'ipn', 'reconciliation_status' => 'required']);
    expect(DB::table('enrollment_grants')->count())->toBe(0);
    expect(fn () => DB::table('payments')->where('id', $f['payment'])->update(['reconciliation_status' => 'resolved']))->toThrow(QueryException::class);
    DB::table('payments')->where('id', $f['payment'])->update(['reconciliation_status' => 'resolved', 'reconciled_by' => $f['admin'], 'reconciled_at' => '2026-11-18 12:00:00', 'reconciliation_outcome' => 'no_change', 'reconciliation_reference' => 'CASE-1']);
    expect(DB::table('payments')->value('reconciliation_status'))->toBe('resolved');
});

test('allocations enforce exact half up rounding and unique recognition', function (array $changes): void {
    $f = mvpSchemaFixture();
    $data = mvpAllocationData($f);
    expect(fn () => DB::table('revenue_allocations')->insert(array_replace($data, $changes)))->toThrow(QueryException::class);
    DB::table('revenue_allocations')->insert($data);
    expect(fn () => DB::table('revenue_allocations')->insert($data))->toThrow(QueryException::class);
})->with([
    'conserved total but wrong rounding' => [['instructor_amount' => 3, 'platform_amount' => 2, 'rounding_delta' => '-0.500000']],
    'wrong delta' => [['rounding_delta' => 0]],
    'wrong total' => [['platform_amount' => 2]],
]);

test('zero gateway fee is an explicit confirmation without overwriting unknown allocation', function (): void {
    $f = mvpSchemaFixture();
    $allocation = DB::table('revenue_allocations')->insertGetId(mvpAllocationData($f));
    $data = ['allocation_id' => $allocation, 'idempotency_key' => 'fee-1', 'kind' => 'gateway_fee_confirmation', 'instructor_delta' => 0, 'platform_delta' => 0, 'basis_delta' => 0, 'gateway_fee_delta' => 0, 'reason' => 'Confirmed fee zero', 'approved_by' => $f['admin'], 'approved_at' => $f['stamp']['created_at'], 'effective_at' => $f['stamp']['created_at'], 'created_at' => $f['stamp']['created_at'], 'evidence_key' => 'fee-proof', 'evidence_hash' => str_repeat('a', 64)];
    $adjustment = DB::table('financial_adjustments')->insertGetId($data);
    expect(DB::table('revenue_allocations')->value('gateway_fee_amount'))->toBeNull();
    expect(DB::table('financial_adjustments')->value('gateway_fee_delta'))->toBe('0.00');
    expect(fn () => DB::table('financial_adjustments')->insert($data))->toThrow(QueryException::class);
    expect(fn () => DB::table('financial_adjustments')->where('id', $adjustment)->update(['kind' => 'reversal', 'reverses_id' => $adjustment]))->toThrow(QueryException::class);
});

test('payout supports partial items but rejects duplicate pairs and a different confirming admin', function (): void {
    $f = mvpSchemaFixture();
    $allocation = DB::table('revenue_allocations')->insertGetId(mvpAllocationData($f));
    $payoutData = $f['stamp'] + ['instructor_id' => $f['instructor'], 'environment' => 'sandbox', 'payout_number' => 'PAYOUT-1', 'idempotency_key' => 'payout-1', 'amount' => 2, 'channel_account' => 'bank-source', 'destination_snapshot' => 'encrypted-destination', 'created_by' => $f['admin']];
    $first = DB::table('payouts')->insertGetId($payoutData);
    $second = DB::table('payouts')->insertGetId(array_replace($payoutData, ['payout_number' => 'PAYOUT-2', 'idempotency_key' => 'payout-2']));
    $item = ['payout_id' => $first, 'allocation_id' => $allocation, 'amount' => 2, 'created_at' => $f['stamp']['created_at']];
    DB::table('payout_items')->insert($item);
    DB::table('payout_items')->insert(array_replace($item, ['payout_id' => $second]));
    expect(DB::table('payout_items')->sum('amount'))->toBe('4.00');
    expect(fn () => DB::table('payout_items')->insert($item))->toThrow(QueryException::class);
    expect(fn () => DB::table('payouts')->where('id', $first)->update(['confirmed_by' => $f['instructor'], 'confirmed_at' => $f['stamp']['created_at']]))->toThrow(QueryException::class);
    expect(fn () => DB::table('payouts')->where('id', $first)->update(['status' => 'succeeded']))->toThrow(QueryException::class);
    DB::table('payouts')->where('id', $first)->update(['status' => 'unknown', 'approved_at' => $f['stamp']['created_at']]);
    expect(DB::table('payout_items')->where('payout_id', $first)->count())->toBe(1);
});

test('review and audit retain their subjects and require valid data', function (): void {
    $f = mvpSchemaFixture();
    expect(fn () => DB::table('reviews')->insert($f['stamp'] + ['enrollment_id' => $f['enrollment'], 'rating' => 6]))->toThrow(QueryException::class);
    DB::table('reviews')->insert($f['stamp'] + ['enrollment_id' => $f['enrollment'], 'rating' => 5]);
    expect(fn () => DB::table('reviews')->where('enrollment_id', $f['enrollment'])->update(['deleted_at' => $f['stamp']['created_at']]))->toThrow(QueryException::class);
    $event = ['actor_id' => $f['admin'], 'action' => 'user.locked', 'subject_user_id' => $f['learner'], 'idempotency_key' => 'event-1', 'occurred_at' => $f['stamp']['created_at'], 'created_at' => $f['stamp']['created_at']];
    DB::table('audit_logs')->insert($event);
    expect(fn () => DB::table('audit_logs')->insert($event))->toThrow(QueryException::class);
    expect(fn () => DB::table('audit_logs')->insert(array_replace($event, ['idempotency_key' => 'event-2', 'subject_user_id' => null])))->toThrow(QueryException::class);
    expect(fn () => DB::table('users')->where('id', $f['admin'])->delete())->toThrow(QueryException::class);
});

test('webhook delivery is unique and cannot be applied without verification and a matched payment', function (): void {
    $f = mvpSchemaFixture();
    $data = $f['stamp'] + ['provider' => 'vnpay', 'environment' => 'sandbox', 'merchant_account' => 'merchant', 'delivery_key' => str_repeat('a', 64), 'source' => 'ipn', 'payload' => '{}', 'payload_hash' => str_repeat('b', 64), 'received_at' => $f['stamp']['created_at']];
    $notification = DB::table('payment_notifications')->insertGetId($data);
    expect(fn () => DB::table('payment_notifications')->insert($data))->toThrow(QueryException::class);
    expect(fn () => DB::table('payment_notifications')->where('id', $notification)->update(['processing_status' => 'applied', 'processed_at' => $f['stamp']['created_at']]))->toThrow(QueryException::class);
    DB::table('payment_notifications')->where('id', $notification)->update(['payment_id' => $f['payment'], 'verification_status' => 'valid', 'processing_status' => 'applied', 'processed_at' => $f['stamp']['created_at']]);
    expect(DB::table('payment_notifications')->value('processing_status'))->toBe('applied');
});

test('lesson course membership and submission decisions are constrained', function (): void {
    $f = mvpSchemaFixture();
    $other = DB::table('courses')->insertGetId($f['stamp'] + ['title' => 'Other', 'slug' => 'other', 'category_id' => $f['category'], 'instructor_id' => $f['instructor']]);
    expect(fn () => DB::table('lessons')->where('id', $f['lesson'])->update(['course_id' => $other]))->toThrow(QueryException::class);
    $data = $f['stamp'] + ['course_id' => $f['course'], 'revision_id' => $f['revision'], 'submitted_by' => $f['instructor'], 'submitted_at' => $f['stamp']['created_at']];
    $submission = DB::table('course_submissions')->insertGetId($data);
    expect(fn () => DB::table('course_submissions')->insert($data))->toThrow(QueryException::class);
    expect(fn () => DB::table('course_submissions')->where('id', $submission)->update(['status' => 'cancelled']))->toThrow(QueryException::class);
    expect(fn () => DB::table('course_submissions')->where('id', $submission)->update(['status' => 'approved']))->toThrow(QueryException::class);
    DB::table('course_submissions')->where('id', $submission)->update(['status' => 'rejected', 'reviewed_by' => $f['admin'], 'reviewed_at' => $f['stamp']['created_at'], 'reason' => 'Missing content']);
    expect(DB::table('course_submissions')->value('status'))->toBe('rejected');
});
