<?php

use App\Filament\Pages\VnpayPayments;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Payment;
use App\Models\User;
use App\Services\PublishRevenuePolicy;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/../Support/VnpayPurchase.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config([
        'services.vnpay.tmn_code' => 'TESTLN01',
        'services.vnpay.hash_secret' => 'test-secret-key',
        'services.vnpay.callback_base_url' => 'https://learnova.example.test',
        'services.vnpay.query_ip_address' => '127.0.0.1',
    ]);
    $this->travelTo('2050-03-01 01:00:00');
    Http::preventStrayRequests();
});

function vnpayQueryResponse(Payment $payment, array $overrides = []): array
{
    $fields = array_replace([
        'vnp_ResponseId' => 'QUERY123',
        'vnp_Command' => 'querydr',
        'vnp_ResponseCode' => '00',
        'vnp_Message' => 'Query successful',
        'vnp_TmnCode' => 'TESTLN01',
        'vnp_TxnRef' => $payment->provider_order_id,
        'vnp_Amount' => '49900500',
        'vnp_BankCode' => 'NCB',
        'vnp_PayDate' => '20500301080100',
        'vnp_TransactionNo' => vnpayIpn($payment)['vnp_TransactionNo'],
        'vnp_TransactionType' => '01',
        'vnp_TransactionStatus' => '00',
        'vnp_OrderInfo' => 'Thanh toan don hang '.$payment->order_id,
        'vnp_PromotionCode' => '',
        'vnp_PromotionAmount' => '',
    ], $overrides);

    return [...$fields, 'vnp_SecureHash' => hash_hmac('sha512', implode('|', $fields), 'test-secret-key')];
}

test('scheduled VNPAY queries settle a purchase even when the buyer never returns and a late IPN is idempotent', function (): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    $response = vnpayQueryResponse($payment);
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::response($response)]);

    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    Http::assertNothingSent();
    $this->travel(3)->minutes();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    $this->artisan('payments:vnpay-reconcile', ['order' => $order->order_number])->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($payment): bool {
        $data = $request->data();
        $signed = "{$data['vnp_RequestId']}|2.1.0|querydr|TESTLN01|{$payment->provider_order_id}"
            ."|20500301080000|20500301080300|127.0.0.1|Tra cuu giao dich {$payment->provider_order_id}";

        return $request->method() === 'POST' && $data['vnp_TransactionDate'] === '20500301080000'
            && $data['vnp_SecureHash'] === hash_hmac('sha512', $signed, 'test-secret-key');
    });

    $this->assertDatabaseHas('payment_notifications', [
        'payment_id' => $payment->id, 'source' => 'query', 'verification_status' => 'valid', 'processing_status' => 'applied',
    ]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded', 'verification_source' => 'query', 'next_reconcile_at' => null]);
    $this->get(route('orders.payment.show', $order->order_number))->assertSee('Thanh toán thành công.');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '02');
    expect($order->refresh()->settled_payment_id)->toBe($payment->id)
        ->and($payment->grant()->count())->toBe(1)
        ->and($payment->allocation()->count())->toBe(1);
});

test('unconfirmed VNPAY queries keep the payment processing and can be retried', function (string $failure): void {
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    $success = vnpayQueryResponse($payment);
    $response = match ($failure) {
        'api error' => Http::response(['vnp_ResponseCode' => '91']),
        'bad signature' => Http::response([...$success, 'vnp_SecureHash' => str_repeat('0', 128)]),
        'wrong reference' => Http::response(vnpayQueryResponse($payment, ['vnp_TxnRef' => 'OTHER'])) ,
        'wrong amount' => Http::response(vnpayQueryResponse($payment, ['vnp_Amount' => '49900400'])),
        'reversed' => Http::response(vnpayQueryResponse($payment, ['vnp_TransactionStatus' => '04'])),
    };
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::sequence()->pushResponse($response)->push($success)]);

    $this->travel(3)->minutes();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    Http::assertSentCount(1);
    expect($payment->refresh()->status)->toBe('processing')->and($payment->grant()->exists())->toBeFalse();

    $this->travel(10)->minutes();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    Http::assertSentCount(2);
    expect($payment->refresh()->status)->toBe('succeeded');
})->with(['api error', 'bad signature', 'wrong reference', 'wrong amount', 'reversed']);

test('a verified VNPAY query can confirm a failed payment and allow the buyer to retry', function (): void {
    $order = vnpayOrder();
    $checkout = route('orders.payment.vnpay', $order->order_number);
    $this->actingAs($order->buyer)->post($checkout)->assertStatus(303);
    $payment = $order->payments()->sole();
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::response(vnpayQueryResponse($payment, [
        'vnp_TransactionStatus' => '02', 'vnp_TransactionNo' => '0', 'vnp_PayDate' => '',
    ]))]);

    $this->artisan('payments:vnpay-reconcile', ['order' => $order->order_number])->assertSuccessful();
    $this->get(route('orders.payment.show', $order->order_number))->assertSee('Thanh toán thất bại.');
    $this->post($checkout)->assertStatus(303);

    expect($payment->refresh()->status)->toBe('failed')->and($order->payments()->count())->toBe(2);
    Http::assertSentCount(1);
});

test('a VNPAY query for an expired order can be reconciled by an admin with archived query evidence', function (): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::response(vnpayQueryResponse($payment))]);

    $this->travel(61)->minutes();
    $this->artisan('payments:vnpay-reconcile', ['order' => $order->order_number])->assertSuccessful();
    expect($order->refresh()->status)->toBe('expired')->and($payment->grant()->exists())->toBeFalse();

    Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Processing, $payment)
        ->callAction(TestAction::make('settle_late_payment')->table($payment))
        ->assertNotified('Đã cấp quyền học và phân bổ doanh thu.');

    expect($order->refresh()->status)->toBe('paid')
        ->and($payment->refresh()->reconciliation_status)->toBe('resolved')
        ->and($payment->grant()->count())->toBe(1)
        ->and($payment->allocation()->count())->toBe(1);
    Http::assertSentCount(1);
});
