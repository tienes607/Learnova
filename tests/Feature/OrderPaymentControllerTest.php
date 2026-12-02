<?php

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\User;
use App\Services\PublishRevenuePolicy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(DatabaseTransactions::class);

const MOMO_CREATE_URL = 'https://test-payment.momo.vn/v2/gateway/api/create';
const MOMO_HOSTED_URL = 'https://test-payment.momo.vn/v2/gateway/pay?t=test-checkout';

beforeEach(function (): void {
    config([
        'services.momo.partner_code' => 'TEST-LEARNOVA',
        'services.momo.access_key' => 'test-access-key',
        'services.momo.secret_key' => 'test-secret-key',
        'services.momo.callback_base_url' => 'https://learnova.example.test',
    ]);
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2050-03-01 01:00:00'));
});

test('a buyer can open MoMo at the stored price and resume the same payment', function (): void {
    $order = momoOrder();
    Http::fake([MOMO_CREATE_URL => fn (Request $request) => Http::response(momoCreateResult($request))]);
    $startUrl = route('orders.payment.momo', ['order' => $order->order_number]);

    $this->actingAs($order->buyer)->get(route('orders.payment.show', ['order' => $order->order_number]))
        ->assertOk()->assertSee('Thanh toán bằng MoMo');
    $this->post($startUrl, ['amount' => 1000])->assertRedirect(MOMO_HOSTED_URL);
    $this->post($startUrl)->assertRedirect(MOMO_HOSTED_URL);

    $payment = $order->payments()->sole();
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id,
        'amount' => '499005.00',
        'status' => 'processing',
        'verified_at' => null,
    ]);
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($order, $payment): bool {
        $redirectUrl = 'https://learnova.example.test/orders/'.$order->order_number.'/payment';
        $ipnUrl = 'https://learnova.example.test/payments/momo/ipn';
        $signedData = 'accessKey=test-access-key&amount=499005&extraData=&ipnUrl='.$ipnUrl
            .'&orderId='.$payment->provider_order_id.'&orderInfo=Learnova order '.$order->id
            .'&partnerCode=TEST-LEARNOVA&redirectUrl='.$redirectUrl
            .'&requestId='.$payment->request_id.'&requestType=captureWallet';

        return $request['redirectUrl'] === $redirectUrl && $request['ipnUrl'] === $ipnUrl
            && $request['amount'] === 499005 && $request['autoCapture'] === true
            && $request['signature'] === hash_hmac('sha256', $signedData, 'test-secret-key');
    });
});

test('checkout hides the payment action and rejects orders outside the MoMo amount limits', function (int $amount): void {
    $order = momoOrder();
    $order->forceFill(['list_price' => $amount, 'amount' => $amount])->save();
    $parameters = ['order' => $order->order_number];

    $this->actingAs($order->buyer)->get(route('orders.payment.show', $parameters))
        ->assertOk()->assertDontSee('Thanh toán bằng MoMo');
    $this->post(route('orders.payment.momo', $parameters))->assertSessionHasErrors('payment');

    expect($order->payments()->exists())->toBeFalse();
    Http::assertNothingSent();
})->with([999, 50_000_001]);

test('a payment from another merchant cannot be resumed from the order page', function (): void {
    $order = momoOrder();
    momoAttempt($order, ['merchant_account' => 'OTHER-MERCHANT', 'pay_url' => MOMO_HOSTED_URL]);
    $parameters = ['order' => $order->order_number];

    $this->actingAs($order->buyer)->get(route('orders.payment.show', $parameters))
        ->assertOk()->assertDontSee('Thanh toán bằng MoMo');
    $this->post(route('orders.payment.momo', $parameters))->assertSessionHasErrors('payment');

    expect($order->payments()->count())->toBe(1);
    Http::assertNothingSent();
});

test('an ambiguous create response retains the attempt and retries with the same provider identity', function (): void {
    $order = momoOrder();
    $calls = 0;
    Http::fake([
        MOMO_CREATE_URL => function (Request $request) use (&$calls) {
            return ++$calls === 1 ? Http::response(status: 502) : Http::response(momoCreateResult($request));
        },
    ]);
    $startUrl = route('orders.payment.momo', ['order' => $order->order_number]);

    $this->actingAs($order->buyer)->post($startUrl)->assertSessionHasErrors('payment');
    $payment = $order->payments()->sole();
    expect($payment->status)->toBe('unknown');

    $this->post($startUrl)->assertRedirect(MOMO_HOSTED_URL);

    expect($order->payments()->sole()->id)->toBe($payment->id);
    Http::assertSentCount(2);
    expect(Http::recorded()->every(fn (array $exchange): bool => $exchange[0]['orderId'] === $payment->provider_order_id
        && $exchange[0]['requestId'] === $payment->request_id))->toBeTrue();
});

test('checkout rejects a hosted URL outside the MoMo Sandbox host', function (): void {
    $order = momoOrder();
    Http::fake([MOMO_CREATE_URL => fn (Request $request) => Http::response([
        ...momoCreateResult($request), 'payUrl' => 'https://example.test/pay',
    ])]);

    $this->actingAs($order->buyer)->post(route('orders.payment.momo', ['order' => $order->order_number]))
        ->assertRedirectToRoute('orders.payment.show', ['order' => $order->order_number])
        ->assertSessionHasErrors('payment');

    expect($order->payments()->sole()->pay_url)->toBeNull();
    Http::assertSentCount(1);
});

test('only the student who owns the order can pay or see its status', function (): void {
    $order = momoOrder();
    $parameters = ['order' => $order->order_number];

    $this->get(route('orders.payment.show', $parameters))->assertUnauthorized();

    $this->actingAs(User::factory()->create());
    $this->get(route('orders.payment.show', $parameters))->assertNotFound();
    $this->post(route('orders.payment.momo', $parameters))->assertNotFound();

    expect($order->payments()->count())->toBe(0);
    Http::assertNothingSent();
});

test('the browser return renders stored status regardless of the query parameters', function (): void {
    $order = momoOrder();
    $payment = momoAttempt($order, ['status' => 'processing']);

    $this->actingAs($order->buyer)->get(route('orders.payment.show', [
        'order' => $order->order_number,
        'resultCode' => 0,
        'transId' => 555,
    ]))->assertOk()
        ->assertSee('Đang xử lý thanh toán.')
        ->assertDontSee('Thanh toán thành công.');

    expect($payment->fresh()->status)->toBe('processing')
        ->and($order->fresh()->status)->toBe('pending');
});

test('a valid IPN pays the order and grants access and revenue only once', function (): void {
    $order = momoOrder();
    $payment = momoAttempt($order);
    $policy = app(PublishRevenuePolicy::class)->publish(User::factory()->admin()->create(), [
        'instructor_share_pct' => 70,
        'waiting_period_days' => 7,
        'effective_from' => '2050-03-01 01:00:00',
    ]);
    $payload = momoIpn($payment);

    $this->postJson(route('payments.momo.ipn'), $payload)->assertNoContent();
    $this->postJson(route('payments.momo.ipn'), array_reverse($payload, true))->assertNoContent();
    $this->postJson(route('payments.momo.ipn'), momoIpn($payment, ['message' => 'Already processed.']))->assertNoContent();
    $this->postJson(route('payments.momo.ipn'), momoIpn($payment, ['resultCode' => 1006]))->assertNoContent();

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'settled_payment_id' => $payment->id]);
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id,
        'status' => 'succeeded',
        'provider_transaction_id' => (string) $payload['transId'],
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

    $this->actingAs($order->buyer)->get(route('orders.payment.show', ['order' => $order->order_number]))
        ->assertSee('Thanh toán thành công.')
        ->assertDontSee('Thanh toán bằng MoMo');
});

test('invalid or mismatched MoMo IPNs return 400 and never grant access', function (array $fields, string $verification, bool $validSignature): void {
    $order = momoOrder();
    $payment = momoAttempt($order);
    $payload = momoIpn($payment, $fields);
    if (! $validSignature) {
        $payload['signature'] = str_repeat('0', 64);
    }

    $this->postJson(route('payments.momo.ipn'), $payload)->assertBadRequest();

    $this->assertDatabaseHas('payment_notifications', [
        'payload_hash' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
        'processing_status' => 'rejected',
        'verification_status' => $verification,
    ]);
    expect($order->fresh()->status)->toBe('pending')
        ->and($payment->fresh()->status)->toBe('pending')
        ->and($payment->grant()->exists())->toBeFalse()
        ->and($payment->allocation()->exists())->toBeFalse();
})->with([
    'bad signature' => [[], 'invalid', false],
    'wrong merchant' => [['partnerCode' => 'ANOTHER-PARTNER'], 'invalid', true],
    'wrong amount' => [['amount' => 1000], 'valid', true],
    'wrong order' => [['orderId' => 'ANOTHER-ORDER'], 'valid', true],
    'wrong request' => [['requestId' => 'ANOTHER-REQUEST'], 'valid', true],
    'missing transaction ID' => [['transId' => 0], 'valid', true],
]);

test('malformed notifications return 422 outside the signed processing flow', function (): void {
    $this->postJson(route('payments.momo.ipn'), ['resultCode' => 0])->assertUnprocessable();

    $this->assertDatabaseMissing(PaymentNotification::class, [
        'payload_hash' => hash('sha256', '{"resultCode":0}'),
    ]);
});

test('MoMo result codes distinguish confirmed failures from unsettled payments', function (int $resultCode, string $status, string $label): void {
    $order = momoOrder();
    $payment = momoAttempt($order);

    $this->postJson(route('payments.momo.ipn'), momoIpn($payment, [
        'resultCode' => $resultCode,
        'payType' => '',
    ]))->assertNoContent();

    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => $status, 'verification_source' => 'ipn']);
    expect($order->fresh()->status)->toBe('pending')
        ->and($payment->grant()->exists())->toBeFalse();
    $this->actingAs($order->buyer)->get(route('orders.payment.show', ['order' => $order->order_number]))->assertSee($label);
})->with([
    'confirmed failure' => [1006, 'failed', 'Thanh toán thất bại.'],
    'still processing' => [7000, 'processing', 'Đang xử lý thanh toán.'],
    'authorized' => [9000, 'processing', 'Đang xử lý thanh toán.'],
    'unrecognized' => [9999, 'unknown', 'Đang xử lý thanh toán.'],
]);

test('a verified failure allows a new payment attempt for the same order', function (): void {
    $order = momoOrder();
    $previous = momoAttempt($order);
    Http::fake([MOMO_CREATE_URL => fn (Request $request) => Http::response(momoCreateResult($request))]);

    $this->postJson(route('payments.momo.ipn'), momoIpn($previous, ['resultCode' => 1006]))->assertNoContent();
    $this->actingAs($order->buyer)->post(route('orders.payment.momo', ['order' => $order->order_number]))
        ->assertRedirect(MOMO_HOSTED_URL);

    $new = $order->payments()->where('status', 'processing')->sole();
    expect($new->provider_order_id)->not->toBe($previous->provider_order_id)
        ->and($previous->fresh()->status)->toBe('failed');
    Http::assertSentCount(1);
});

test('two successful transactions for the same course flag the second charge for reconciliation', function (): void {
    $firstOrder = momoOrder();
    $first = momoAttempt($firstOrder);
    $secondOrder = momoOrder($firstOrder->course, $firstOrder->buyer);
    $second = momoAttempt($secondOrder);

    $this->postJson(route('payments.momo.ipn'), momoIpn($first))->assertNoContent();
    $this->postJson(route('payments.momo.ipn'), momoIpn($second))->assertNoContent();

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
    $order = momoOrder();
    $payment = momoAttempt($order, ['status' => 'processing']);
    $parameters = ['order' => $order->order_number];
    $this->travelTo($order->expires_at);

    $this->actingAs($order->buyer)->get(route('orders.payment.show', $parameters))
        ->assertSee('Đã hết hạn')->assertSee('Đang xử lý thanh toán.');
    $this->post(route('orders.payment.momo', $parameters))->assertSessionHasErrors('payment');

    $this->postJson(route('payments.momo.ipn'), momoIpn($payment))->assertNoContent();

    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded', 'reconciliation_status' => 'required']);
    expect($order->fresh()->status)->toBe('expired')
        ->and($payment->grant()->exists())->toBeFalse()
        ->and($payment->allocation()->exists())->toBeFalse();
    Http::assertNothingSent();
});

function momoOrder(?Course $course = null, ?User $buyer = null): Order
{
    if ($course === null) {
        $course = Course::factory()->create(['price' => 499005]);
        $revision = CourseRevision::factory()->for($course)->create();
        $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();
    }

    return Order::factory()->forCourse($course, $buyer ?? User::factory()->create())->create();
}

/** @param array<string, mixed> $attributes */
function momoAttempt(Order $order, array $attributes = []): Payment
{
    return Payment::factory()->forOrder($order)->create([
        'merchant_account' => 'TEST-LEARNOVA',
        ...$attributes,
    ]);
}

/** @return array<string, int|string> */
function momoCreateResult(Request $request): array
{
    return [
        'partnerCode' => $request['partnerCode'],
        'requestId' => $request['requestId'],
        'orderId' => $request['orderId'],
        'amount' => $request['amount'],
        'resultCode' => 0,
        'payUrl' => MOMO_HOSTED_URL,
    ];
}

/** @param array<string, int|string> $overrides @return array<string, int|string> */
function momoIpn(Payment $payment, array $overrides = []): array
{
    $payload = [
        'amount' => (int) $payment->amount,
        'extraData' => '',
        'message' => ' Đã nhận phản hồi ',
        'orderId' => $payment->provider_order_id,
        'orderInfo' => 'Learnova order '.$payment->order_id,
        'orderType' => 'momo_wallet',
        'partnerCode' => $payment->merchant_account,
        'payType' => 'qr',
        'requestId' => $payment->request_id,
        'responseTime' => now()->getTimestampMs(),
        'resultCode' => 0,
        'transId' => 4_000_000_000 + $payment->id,
        ...$overrides,
    ];
    $data = "accessKey=test-access-key&amount={$payload['amount']}&extraData={$payload['extraData']}"
        ."&message={$payload['message']}&orderId={$payload['orderId']}&orderInfo={$payload['orderInfo']}"
        ."&orderType={$payload['orderType']}&partnerCode={$payload['partnerCode']}&payType={$payload['payType']}"
        ."&requestId={$payload['requestId']}&responseTime={$payload['responseTime']}&resultCode={$payload['resultCode']}"
        ."&transId={$payload['transId']}";

    return [...$payload, 'signature' => hash_hmac('sha256', $data, 'test-secret-key')];
}
