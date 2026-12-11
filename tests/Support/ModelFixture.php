<?php

use App\Models\RevenuePolicy;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** @return array{root: Model, models: array<string, Model>} */
function modelFixture(string $target): array
{
    $models = [];
    $stamp = '2026-11-18 00:00:00.000000';
    $key = (string) Str::uuid();

    /** @param class-string<Model> $class @param array<string, mixed> $attributes */
    $insert = function (string $class, array $attributes): Model {
        $model = new $class;
        foreach ($attributes as $column => $value) {
            $model->setAttribute($column, $value);
        }
        $model->saveOrFail();

        return $model->refresh();
    };

    $get = function (string $name) use (&$get, &$models, $insert, $stamp, $key): Model {
        if (isset($models[$name])) {
            return $models[$name];
        }

        if (in_array($name, ['User', 'Instructor', 'Admin'], true)) {
            $role = match ($name) {
                'Instructor' => 'instructor',
                'Admin' => 'admin',
                default => 'student',
            };

            return $models[$name] = $insert(User::class, [
                'name' => $name,
                'email' => '  '.strtoupper($name).'-'.$key.'@EXAMPLE.TEST  ',
                'password' => 'test-password-only',
                'role' => $role,
            ]);
        }

        $attributes = match ($name) {
            'Category' => ['name' => 'Lập trình', 'slug' => 'category-'.$key],
            'RevenuePolicy' => [
                'version' => ((int) RevenuePolicy::max('version')) + 1,
                'effective_from' => $stamp, 'instructor_rate' => '0.700000',
                'basis_rule' => 'net_paid_before_gateway_fee', 'fee_bearer' => 'platform',
                'fee_rule' => 'platform_absorbs_gateway_fee',
                'rounding_rule' => 'half_up_instructor_remainder_platform',
                'waiting_period_days' => 7, 'eligibility_basis' => 'payment_verified_at',
                'approved_by' => $get('Admin')->id, 'approved_at' => $stamp,
            ],
            'Course' => [
                'instructor_id' => $get('Instructor')->id, 'category_id' => $get('Category')->id,
                'title' => 'PHP căn bản', 'slug' => 'course-'.$key, 'price' => '0.00',
            ],
            'CourseRevision' => [
                'course_id' => $get('Course')->id, 'version_no' => 1, 'source_edit_version' => 1,
                'title' => 'PHP căn bản', 'category_id' => $get('Category')->id,
                'content_snapshot' => ['fixture' => true], 'snapshot_hash' => str_repeat('a', 64),
                'created_by' => $get('Instructor')->id,
            ],
            'Section' => ['course_id' => $get('Course')->id, 'title' => 'Mở đầu', 'order_index' => 1],
            'Lesson' => [
                'section_id' => $get('Section')->id, 'course_id' => $get('Course')->id,
                'title' => 'Biến', 'media_type' => 'text', 'order_index' => 1,
            ],
            'LessonAsset' => [
                'lesson_id' => $get('Lesson')->id, 'kind' => 'document', 'storage_disk' => 'local',
                'object_key' => 'test/'.$key.'.pdf', 'original_name' => 'lesson.pdf',
                'mime_type' => 'application/pdf', 'size_bytes' => 10,
                'sha256' => str_repeat('b', 64), 'order_index' => 1,
            ],
            'CourseSubmission' => [
                'course_id' => $get('Course')->id, 'revision_id' => $get('CourseRevision')->id,
                'submitted_by' => $get('Instructor')->id, 'submitted_at' => $stamp,
            ],
            'Enrollment' => [
                'user_id' => $get('User')->id, 'course_id' => $get('Course')->id,
                'enrolled_at' => $stamp,
            ],
            'EnrollmentGrant' => [
                'enrollment_id' => $get('Enrollment')->id, 'source' => 'free',
                'source_key' => 'free-'.$key, 'granted_at' => $stamp,
                'granted_revision_id' => $get('CourseRevision')->id,
            ],
            'LessonProgress' => [
                'enrollment_id' => $get('Enrollment')->id, 'lesson_id' => $get('Lesson')->id,
                'is_completed' => true, 'completed_at' => $stamp, 'completion_method' => 'manual',
                'completed_revision_id' => $get('CourseRevision')->id,
            ],
            'Review' => ['enrollment_id' => $get('Enrollment')->id, 'rating' => 5, 'comment' => 'Dễ hiểu'],
            'ReviewReport' => ['review_id' => $get('Review')->id, 'user_id' => $get('User')->id, 'reason' => 'Đề nghị kiểm tra'],
            'Order' => [
                'user_id' => $get('User')->id, 'instructor_id' => $get('Instructor')->id,
                'course_id' => $get('Course')->id, 'purchased_revision_id' => $get('CourseRevision')->id,
                'order_number' => 'order-'.$key, 'checkout_key' => $key, 'course_title' => 'PHP căn bản',
                'list_price' => '5.00', 'discount_amount' => '0.00', 'amount' => '5.00',
                'created_at' => $stamp, 'expires_at' => '2026-11-18 01:00:00.000000',
            ],
            'Payment' => [
                'order_id' => $get('Order')->id, 'environment' => 'sandbox',
                'merchant_account' => 'test-merchant', 'request_id' => $key,
                'provider_order_id' => 'attempt-'.$key, 'amount' => '5.00',
            ],
            'PaymentNotification' => [
                'provider' => 'vnpay', 'environment' => 'sandbox', 'merchant_account' => 'test-merchant',
                'delivery_key' => hash('sha256', $key), 'source' => 'ipn',
                'payload' => ['fixture' => true], 'payload_hash' => str_repeat('c', 64), 'received_at' => $stamp,
            ],
            'RevenueAllocation' => [
                'payment_id' => $get('Payment')->id, 'instructor_id' => $get('Instructor')->id,
                'policy_id' => $get('RevenuePolicy')->id, 'basis_amount' => '5.00',
                'gateway_fee_amount' => null, 'instructor_rate' => '0.700000',
                'instructor_amount' => '4.00', 'platform_amount' => '1.00', 'rounding_delta' => '0.500000',
                'recognized_at' => $stamp, 'eligible_at' => '2026-11-25 00:00:00.000000',
            ],
            'FinancialAdjustment' => [
                'allocation_id' => $get('RevenueAllocation')->id, 'idempotency_key' => $key,
                'kind' => 'gateway_fee_confirmation', 'instructor_delta' => '0.00',
                'platform_delta' => '0.00', 'basis_delta' => '0.00', 'gateway_fee_delta' => '0.00',
                'reason' => 'Xác nhận phí bằng 0', 'approved_by' => $get('Admin')->id,
                'approved_at' => $stamp, 'effective_at' => $stamp,
                'evidence_key' => 'test/fee-'.$key, 'evidence_hash' => str_repeat('d', 64),
            ],
            'Payout' => [
                'instructor_id' => $get('Instructor')->id, 'environment' => 'sandbox',
                'payout_number' => 'payout-'.$key, 'idempotency_key' => $key, 'amount' => '2.00',
                'channel_account' => 'test-source', 'destination_snapshot' => ['fixture' => true],
                'created_by' => $get('Admin')->id,
            ],
            'PayoutItem' => [
                'payout_id' => $get('Payout')->id, 'allocation_id' => $get('RevenueAllocation')->id, 'amount' => '2.00',
            ],
            'AuditLog' => [
                'actor_id' => $get('Admin')->id, 'subject_user_id' => $get('User')->id,
                'action' => 'user.locked', 'idempotency_key' => $key, 'occurred_at' => $stamp,
                'before_data' => ['status' => 'active'], 'after_data' => ['status' => 'locked'],
            ],
            default => throw new InvalidArgumentException('Unknown fixture target: '.$name),
        };

        if (in_array($name, ['EnrollmentGrant', 'LessonProgress', 'Review'], true)) {
            $get('CourseRevision');
            $course = $get('Course');
            $course->published_revision_id = $models['CourseRevision']->id;
            $course->status = 'published';
            $course->published_at = $stamp;
            $course->saveOrFail();
        }
        if (in_array($name, ['LessonProgress', 'Review'], true)) {
            $get('EnrollmentGrant');
            $enrollment = $get('Enrollment');
            $enrollment->started_at = $stamp;
            $enrollment->saveOrFail();
        }
        if ($name === 'Order') {
            $course = $get('Course');
            $course->price = '5.00';
            $course->published_revision_id = $get('CourseRevision')->id;
            $course->status = 'published';
            $course->published_at = $stamp;
            $course->saveOrFail();
        }
        if ($name === 'RevenueAllocation') {
            $payment = $get('Payment');
            $payment->status = 'succeeded';
            $payment->provider_transaction_id = 'transaction-'.$key;
            $payment->verified_at = $stamp;
            $payment->succeeded_at = $stamp;
            $payment->verification_source = 'query';
            $payment->saveOrFail();
            $order = $get('Order');
            $order->status = 'paid';
            $order->settled_payment_id = $payment->id;
            $order->paid_at = $stamp;
            $order->saveOrFail();
        }
        if ($name === 'AuditLog') {
            $user = $get('User');
            $user->status = 'locked';
            $user->saveOrFail();
        }

        $class = 'App\\Models\\'.$name;

        return $models[$name] = $insert($class, $attributes);
    };

    $root = $get($target);

    return ['root' => $root, 'models' => $models];
}
