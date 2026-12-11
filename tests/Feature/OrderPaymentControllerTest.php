<?php

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\DemoWallet;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\User;
use App\Services\PublishRevenuePolicy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config([
        'services.vnpay.tmn_code' => 'TESTLN01',
        'services.vnpay.hash_secret' => 'test-secret-key',
        'services.vnpay.callback_base_url' => 'https://learnova.example.test',
    ]);
    $this->travelTo(Carbon::parse('2050-03-01 01:00:00'));
});

test('a buyer can open a signed VNPAY checkout at the stored price and resume the same payment', function (): void {
    $order = vnpayOrder();
    $startUrl = route('orders.payment.vnpay', $order->order_number);
    $this->actingAs($order->buyer)->get(route('orders.payment.show', $order->order_number))
        ->assertOk()->assertSee('Thanh toán bằng VNPAY');
    $first = $this->post($startUrl, ['amount' => 12345])->assertStatus(303);
    $payment = $order->payments()->sole();
    $this->post($startUrl)->assertRedirect($payment->pay_url);
    expect($first->headers->get('Location'))->toBe($payment->pay_url)
        ->and($payment->provider)->toBe('vnpay')->and($payment->status)->toBe('processing');

    $returnUrl = urlencode('https://learnova.example.test/orders/'.$order->order_number.'/payment');
    $created = now('Asia/Ho_Chi_Minh')->format('YmdHis');
    $expires = $order->expires_at->setTimezone('Asia/Ho_Chi_Minh')->format('YmdHis');
    $query = "vnp_Amount=49900500&vnp_Command=pay&vnp_CreateDate={$created}&vnp_CurrCode=VND"
        ."&vnp_ExpireDate={$expires}&vnp_IpAddr=127.0.0.1&vnp_Locale=vn&vnp_OrderInfo=Thanh+toan+don+hang+{$order->id}"
        ."&vnp_OrderType=other&vnp_ReturnUrl={$returnUrl}&vnp_TmnCode=TESTLN01&vnp_TxnRef={$payment->provider_order_id}&vnp_Version=2.1.0";
    expect($payment->pay_url)->toBe('https://sandbox.vnpaytest.vn/paymentv2/vpcpay.html?'.$query.'&vnp_SecureHash='.hash_hmac('sha512', $query, 'test-secret-key'));
});

test('checkout hides the payment action and rejects orders outside the VNPAY amount limits', function (int $amount): void {
    $order = vnpayOrder();
    $order->forceFill(['list_price' => $amount, 'amount' => $amount])->save();
    $parameters = ['order' => $order->order_number];

    $this->actingAs($order->buyer)->get(route('orders.payment.show', $parameters))
        ->assertOk()->assertDontSee('Thanh toán bằng VNPAY');
    $this->post(route('orders.payment.vnpay', $parameters))->assertSessionHasErrors('payment');

    expect($order->payments()->exists())->toBeFalse();
})->with([4_999, 1_000_000_001]);

test('a payment from another merchant cannot be resumed from the order page', function (): void {
    $order = vnpayOrder();
    vnpayAttempt($order, ['merchant_account' => 'OTHER-MERCHANT', 'pay_url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?demo=1']);
    $parameters = ['order' => $order->order_number];

    $this->actingAs($order->buyer)->get(route('orders.payment.show', $parameters))
        ->assertOk()->assertDontSee('Thanh toán bằng VNPAY');
    $this->post(route('orders.payment.vnpay', $parameters))->assertSessionHasErrors('payment');

    expect($order->payments()->count())->toBe(1);
});

test('an unresolved legacy charge keeps its provider and cannot be resumed or settled through VNPAY', function (): void {
    $order = vnpayOrder();
    $legacy = vnpayAttempt($order, ['provider' => 'momo', 'status' => 'processing']);

    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))
        ->assertSessionHasErrors('payment');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($legacy)))
        ->assertOk()->assertJsonPath('RspCode', '01');

    expect($order->payments()->sole()->provider)->toBe('momo')
        ->and($legacy->fresh()->status)->toBe('processing')
        ->and($order->fresh()->settled_payment_id)->toBeNull();
});

test('checkout requires a configured merchant and an HTTPS callback base', function (string $setting, string $value): void {
    $order = vnpayOrder();
    config(['services.vnpay.'.$setting => $value]);

    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))
        ->assertSessionHasErrors('payment');
    expect($order->payments()->exists())->toBeFalse();
})->with([['hash_secret', ''], ['tmn_code', ''], ['callback_base_url', 'http://learnova.test']]);

test('checkout refuses to resume an untrusted saved payment URL', function (): void {
    $order = vnpayOrder();
    vnpayAttempt($order, ['pay_url' => 'https://example.test/pay']);

    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))
        ->assertSessionHasErrors('payment');
    expect($order->payments()->count())->toBe(1);
});

test('only the student who owns the order can pay or see its status', function (): void {
    $order = vnpayOrder();
    $parameters = ['order' => $order->order_number];

    $this->get(route('orders.payment.show', $parameters))->assertUnauthorized();

    $this->actingAs(User::factory()->create());
    $this->get(route('orders.payment.show', $parameters))->assertNotFound();
    $this->post(route('orders.payment.vnpay', $parameters))->assertNotFound();

    expect($order->payments()->count())->toBe(0);
});

test('the browser return renders stored status regardless of the query parameters', function (): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order, ['status' => 'processing']);

    $this->actingAs($order->buyer)->get(route('orders.payment.show', [
        'order' => $order->order_number,
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => 555,
    ]))->assertOk()
        ->assertSee('Đang xử lý thanh toán.')
        ->assertDontSee('Thanh toán thành công.');

    expect($payment->fresh()->status)->toBe('processing')
        ->and($order->fresh()->status)->toBe('pending');
});

test('a valid IPN pays the order and grants access and revenue only once', function (): void {
    $wallet = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = (int) $wallet->balance();
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $policy = app(PublishRevenuePolicy::class)->publish(User::factory()->admin()->create(), [
        'instructor_share_pct' => 70,
        'waiting_period_days' => 7,
        'effective_from' => '2050-03-01 01:00:00',
    ]);
    $payload = vnpayIpn($payment);

    $this->getJson(route('payments.vnpay.ipn', $payload))->assertOk()->assertJsonPath('RspCode', '00');
    $this->getJson(route('payments.vnpay.ipn', array_reverse($payload, true)))->assertOk()->assertJsonPath('RspCode', '02');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment, ['vnp_OrderInfo' => 'Already processed.'])))->assertOk()->assertJsonPath('RspCode', '02');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02'])))->assertOk()->assertJsonPath('RspCode', '02');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'settled_payment_id' => $payment->id]);
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id,
        'status' => 'succeeded',
        'provider_transaction_id' => (string) $payload['vnp_TransactionNo'],
        'verification_source' => 'ipn',
    ]);
    $this->assertDatabaseHas('enrollment_grants', [
        'payment_id' => $payment->id, 'source' => 'paid', 'granted_revision_id' => $order->purchased_revision_id,
    ]);
    $this->assertDatabaseHas('enrollments', [
        'id' => $payment->grant->enrollment_id, 'user_id' => $order->user_id, 'course_id' => $order->course_id,
    ]);
    $this->assertDatabaseHas('revenue_allocations', [
        'payment_id' => $payment->id, 'policy_id' => $policy->id,
        'basis_amount' => '499005.00', 'instructor_amount' => '349304.00', 'platform_amount' => '149701.00',
        'rounding_delta' => '0.500000', 'eligible_at' => '2050-03-08 01:00:00',
    ]);
    expect($payment->notifications()->where('processing_status', 'applied')->count())->toBe(3);
    expect((int) $wallet->balance())->toBe($openingBalance + 499005);

    $this->actingAs($order->buyer)->get(route('orders.payment.show', ['order' => $order->order_number]))
        ->assertSee('Thanh toán thành công.')
        ->assertDontSee('Thanh toán bằng VNPAY');
});

test('invalid or mismatched VNPAY notifications do not grant access', function (array $fields, string $responseCode, bool $tamper): void {
    $wallet = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = $wallet->balance();
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $payload = vnpayIpn($payment, $fields);
    if ($tamper) {
        $payload['vnp_BankCode'] = 'CHANGED';
    }

    $this->getJson(route('payments.vnpay.ipn', $payload))->assertOk()->assertJsonPath('RspCode', $responseCode);
    $this->assertDatabaseHas('payment_notifications', [
        'payload_hash' => hash('sha256', parse_url(route('payments.vnpay.ipn', $payload), PHP_URL_QUERY)),
        'processing_status' => 'rejected',
        'verification_status' => $responseCode === '97' ? 'invalid' : 'valid',
    ]);
    expect($wallet->balance())->toBe($openingBalance)
        ->and($order->fresh()->status)->toBe('pending')
        ->and($payment->fresh()->status)->toBe('pending')
        ->and($payment->grant()->exists())->toBeFalse()
        ->and($payment->allocation()->exists())->toBeFalse();
})->with([
    'bad signature' => [[], '97', true],
    'wrong merchant' => [['vnp_TmnCode' => 'OTHER001'], '97', false],
    'wrong amount' => [['vnp_Amount' => '100000'], '04', false],
    'wrong currency' => [['vnp_CurrCode' => 'USD'], '04', false],
    'wrong reference' => [['vnp_TxnRef' => 'OTHERORDER'], '01', false],
    'missing transaction number on success' => [['vnp_TransactionNo' => '0'], '99', false],
]);

test('malformed notifications receive the VNPAY error contract before processing', function (): void {
    $this->getJson(route('payments.vnpay.ipn', ['vnp_ResponseCode' => '00']))
        ->assertOk()->assertExactJson(['RspCode' => '99', 'Message' => 'Invalid request']);
    $payment = vnpayAttempt(vnpayOrder());
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)).'&vnp_Amount=100')
        ->assertOk()->assertJsonPath('RspCode', '99');
    $this->assertDatabaseMissing(PaymentNotification::class, ['payment_id' => $payment->id]);
});

test('VNPAY transaction status distinguishes confirmed failures from unsettled payments', function (string $response, string $transaction, string $status, string $label): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment, [
        'vnp_ResponseCode' => $response, 'vnp_TransactionStatus' => $transaction,
    ])))->assertOk()->assertJsonPath('RspCode', '00');

    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => $status, 'result_code' => $response, 'verification_source' => 'ipn']);
    expect($order->fresh()->status)->toBe('pending')->and($payment->grant()->exists())->toBeFalse();
    $this->actingAs($order->buyer)->get(route('orders.payment.show', $order->order_number))->assertSee($label);
})->with([
    'cancelled by buyer' => ['24', '02', 'failed', 'Thanh toán thất bại.'],
    'incomplete' => ['99', '01', 'processing', 'Đang xử lý thanh toán.'],
    'reversal' => ['04', '04', 'unknown', 'Đang xử lý thanh toán.'],
    'conflicting success' => ['24', '00', 'unknown', 'Đang xử lý thanh toán.'],
    'conflicting failure' => ['00', '02', 'unknown', 'Đang xử lý thanh toán.'],
    'unknown status' => ['99', '99', 'unknown', 'Đang xử lý thanh toán.'],
]);

test('a verified failure allows a new payment attempt for the same order', function (): void {
    $order = vnpayOrder();
    $previous = vnpayAttempt($order);

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($previous, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02'])))->assertOk()->assertJsonPath('RspCode', '00');
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', ['order' => $order->order_number]))
        ->assertStatus(303);

    $new = $order->payments()->where('status', 'processing')->sole();
    expect($new->provider_order_id)->not->toBe($previous->provider_order_id)
        ->and($previous->fresh()->status)->toBe('failed');
});

test('two successful transactions for the same course flag the second charge for reconciliation', function (): void {
    $firstOrder = vnpayOrder();
    $first = vnpayAttempt($firstOrder);
    $secondOrder = vnpayOrder($firstOrder->course, $firstOrder->buyer);
    $second = vnpayAttempt($secondOrder);

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($first)))->assertOk()->assertJsonPath('RspCode', '00');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($second)))->assertOk()->assertJsonPath('RspCode', '00');

    expect($firstOrder->fresh()->settled_payment_id)->toBe($first->id)
        ->and($first->grant()->exists())->toBeTrue()
        ->and($secondOrder->fresh()->settled_payment_id)->toBeNull()
        ->and($second->grant()->exists())->toBeFalse()
        ->and($second->allocation()->exists())->toBeFalse();
    $this->assertDatabaseHas('payments', [
        'id' => $second->id, 'status' => 'succeeded', 'reconciliation_status' => 'required',
    ]);
});

test('an expired order cannot start a new payment and a late success is kept for reconciliation', function (): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order, ['status' => 'processing']);
    $parameters = ['order' => $order->order_number];
    $this->travelTo($order->expires_at);

    $this->actingAs($order->buyer)->get(route('orders.payment.show', $parameters))
        ->assertSee('Đã hết hạn')->assertSee('Đang xử lý thanh toán.');
    $this->post(route('orders.payment.vnpay', $parameters))->assertSessionHasErrors('payment');

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertOk()->assertJsonPath('RspCode', '00');

    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded', 'reconciliation_status' => 'required']);
    expect($order->fresh()->status)->toBe('expired')
        ->and($payment->grant()->exists())->toBeFalse()
        ->and($payment->allocation()->exists())->toBeFalse();
});

test('checkout accepts both inclusive VNPAY amount limits', function (int $amount): void {
    $order = vnpayOrder();
    $order->forceFill(['list_price' => $amount, 'amount' => $amount])->saveOrFail();

    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))
        ->assertStatus(303);

    $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount' => $amount, 'status' => 'processing']);
})->with([5_000, 1_000_000_000]);

test('a notification received before the payment deadline can settle an order across midnight', function (): void {
    $this->travelTo(Carbon::parse('2050-03-01 23:30:00'));
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $this->travelTo(Carbon::parse('2050-03-02 00:29:59'));

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertOk()->assertJsonPath('RspCode', '00');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'settled_payment_id' => $payment->id]);
    $this->assertDatabaseHas('enrollment_grants', ['payment_id' => $payment->id]);
});

test('a single provider transaction cannot settle a second order', function (): void {
    $first = vnpayAttempt(vnpayOrder());
    $secondOrder = vnpayOrder();
    $second = vnpayAttempt($secondOrder);
    $payload = vnpayIpn($first);
    $this->getJson(route('payments.vnpay.ipn', $payload))->assertOk()->assertJsonPath('RspCode', '00');

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($second, ['vnp_TransactionNo' => $payload['vnp_TransactionNo']])))
        ->assertOk()->assertJsonPath('RspCode', '99');

    $this->assertDatabaseHas('orders', ['id' => $first->order_id, 'settled_payment_id' => $first->id]);
    $this->assertDatabaseHas('payments', ['id' => $second->id, 'status' => 'pending', 'provider_transaction_id' => null]);
    $this->assertDatabaseHas('orders', ['id' => $secondOrder->id, 'status' => 'pending', 'settled_payment_id' => null]);
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $second->id]);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $second->id]);
});

test('a verified payment in a gap between revenue policies grants learning access and flags the missing allocation', function (): void {
    $admin = User::factory()->admin()->create();
    $data = ['instructor_share_pct' => 70, 'waiting_period_days' => 7];
    $policies = app(PublishRevenuePolicy::class);
    $policies->publish($admin, [...$data, 'effective_from' => '2050-03-02 00:00:00', 'effective_to' => '2050-03-03 00:00:00']);
    $policies->publish($admin, [...$data, 'effective_from' => '2050-03-04 00:00:00']);
    $this->travelTo(Carbon::parse('2050-03-03 00:00:00'));
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertOk()->assertJsonPath('RspCode', '00');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'settled_payment_id' => $payment->id]);
    $this->assertDatabaseHas('enrollment_grants', ['payment_id' => $payment->id, 'granted_revision_id' => $order->purchased_revision_id]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reconciliation_status' => 'required']);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
});

test('a verified success on a cancelled order is retained for reconciliation without granting access', function (): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->saveOrFail();

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertOk()->assertJsonPath('RspCode', '00');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled', 'settled_payment_id' => null]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded', 'reconciliation_status' => 'required']);
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $payment->id]);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
});

test('an unavailable merchant configuration leaves a notification eligible for redelivery', function (): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $payload = vnpayIpn($payment);
    config(['services.vnpay.hash_secret' => '']);

    $this->getJson(route('payments.vnpay.ipn', $payload))->assertOk()->assertJsonPath('RspCode', '99');

    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'pending', 'verified_at' => null]);
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $payment->id]);

    config(['services.vnpay.hash_secret' => 'test-secret-key']);
    $this->getJson(route('payments.vnpay.ipn', $payload))->assertOk()->assertJsonPath('RspCode', '00');
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'settled_payment_id' => $payment->id]);
});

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

/** @param array<string, string> $overrides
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
        'vnp_PayDate' => '20500301080100',
        'vnp_ResponseCode' => '00',
        'vnp_TmnCode' => $payment->merchant_account,
        'vnp_TransactionNo' => (string) (4_000_000_000 + $payment->id),
        'vnp_TransactionStatus' => '00',
        'vnp_TxnRef' => $payment->provider_order_id,
        ...$overrides,
    ];
    ksort($fields);
    $parts = [];
    foreach ($fields as $key => $value) {
        $parts[] = $key.'='.urlencode($value);
    }

    return [...$fields, 'vnp_SecureHash' => hash_hmac('sha512', implode('&', $parts), 'test-secret-key')];
}
