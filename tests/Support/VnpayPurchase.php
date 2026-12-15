<?php

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;

function vnpayOrder(?Course $course = null, ?User $buyer = null): Order
{
    if ($course === null) {
        $course = Course::factory()->create(['price' => 499005]);
        $revision = CourseRevision::factory()->for($course)->create();
        $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();
    }

    return Order::factory()->forCourse($course, $buyer ?? User::factory()->create())->create();
}

/** @param array<string, mixed> $attributes */
function vnpayAttempt(Order $order, array $attributes = []): Payment
{
    return Payment::factory()->forOrder($order)->create([
        'merchant_account' => 'TESTLN01',
        ...$attributes,
    ]);
}

/** @param array<string, string|null> $overrides
 * @return array<string, string>
 */
function vnpayIpn(Payment $payment, array $overrides = []): array
{
    $fields = [
        'vnp_Amount' => (string) ((int) $payment->amount * 100),
        'vnp_BankCode' => 'NCB',
        'vnp_BankTranNo' => 'VNP1234',
        'vnp_CardType' => 'ATM',
        'vnp_OrderInfo' => ' Thanh toan + don hang '.$payment->order_id.' ',
        'vnp_PayDate' => now('Asia/Ho_Chi_Minh')->format('YmdHis'),
        'vnp_ResponseCode' => '00',
        'vnp_TmnCode' => $payment->merchant_account,
        'vnp_TransactionNo' => (string) (4_000_000_000 + $payment->id),
        'vnp_TransactionStatus' => '00',
        'vnp_TxnRef' => $payment->provider_order_id,
        ...$overrides,
    ];
    $fields = array_filter($fields, fn (?string $value): bool => $value !== null);
    ksort($fields);
    $parts = [];
    foreach ($fields as $key => $value) {
        $parts[] = $key.'='.urlencode($value);
    }

    return [...$fields, 'vnp_SecureHash' => hash_hmac('sha512', implode('&', $parts), 'test-secret-key')];
}
