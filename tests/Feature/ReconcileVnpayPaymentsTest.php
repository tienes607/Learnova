<?php

use App\Filament\Pages\ReconciliationCenter;
use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\User;
use App\Services\InstructorPayoutAccount;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use App\Services\PublishRevenuePolicy;
use App\Services\VnpayReconciliationMonitor;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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

test('production checkout and queries use only explicitly enabled live configuration', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    $order = vnpayOrder();
    $live = [
        'enabled' => true, 'tmn_code' => 'LIVE0001', 'hash_secret' => 'live-test-only',
        'payment_url' => 'https://pay.vnpay.vn/paymentv2/vpcpay.html',
        'query_url' => 'https://merchant.vnpay.vn/merchant_webapi/api/transaction',
        'callback_base_url' => 'https://live.example.test', 'query_ip_address' => '8.8.8.8',
    ];
    config(['services.vnpay.production' => [...$live, 'payment_url' => 'https://wrong.example.test/checkout']]);
    $checkout = route('orders.payment.vnpay', $order->order_number);
    $this->actingAs($order->buyer)->withSession(['_token' => 'csrf'])->withHeader('X-CSRF-TOKEN', 'csrf');
    $this->post($checkout)->assertSessionHasErrors('payment');
    config(['services.vnpay.production' => $live, 'services.vnpay.allow_sandbox_in_production' => true]);
    $this->post($checkout)->assertSessionHasErrors('payment');
    config(['services.vnpay.allow_sandbox_in_production' => false]);
    $this->post($checkout)->assertStatus(303);
    $payment = $order->payments()->sole();
    expect($payment->environment)->toBe('production')->and($payment->merchant_account)->toBe('LIVE0001')
        ->and($payment->pay_url)->toStartWith($live['payment_url'].'?')->toContain(urlencode('https://live.example.test'));
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '97');
    $response = vnpayQueryResponse($payment, ['vnp_TmnCode' => 'LIVE0001']);
    unset($response['vnp_SecureHash']);
    $response['vnp_SecureHash'] = hash_hmac('sha512', implode('|', $response), $live['hash_secret']);
    Http::fake([$live['query_url'] => Http::response($response)]);
    $this->post(route('orders.payment.check', $order->order_number))->assertRedirect();
    expect($order->refresh()->status)->toBe('paid');
    Http::assertSent(fn (Request $request): bool => $request->url() === $live['query_url'] && $request['vnp_TmnCode'] === 'LIVE0001');
});

test('a stale reconciliation schedule is visible and manual checks cannot mask it', function (): void {
    $monitor = app(VnpayReconciliationMonitor::class);
    expect($monitor->status()['issue'])->toContain('5 phút');
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    expect($monitor->status()['issue'])->toBeNull();
    $this->travel(6)->minutes();
    $this->artisan('payments:vnpay-reconcile', ['order' => 'LN-NONE'])->assertSuccessful();
    expect($monitor->status()['issue'])->toContain('5 phút');
    config(['services.vnpay.hash_secret' => null]);
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    expect($monitor->status()['issue'])->toContain('Thiếu cấu hình');
});

test('only the buyer can request a signed status check without starting a second charge', function (): void {
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    $check = route('orders.payment.check', $order->order_number);
    $status = route('orders.payment.show', $order->order_number);
    $success = vnpayQueryResponse($payment);
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::sequence()
        ->push([...$success, 'vnp_SecureHash' => str_repeat('0', 128)])->push($success)]);
    $this->get($status)->assertSee($check)->assertSee('Tiếp tục phiên VNPAY');
    $this->actingAs(User::factory()->create())->post($check)->assertNotFound();
    Http::assertNothingSent();

    $this->actingAs($order->buyer)->post($check, ['vnp_ResponseCode' => '00'])->assertRedirect($status);
    $this->post($check)->assertRedirect($status);
    Http::assertSentCount(1);
    expect($order->refresh()->status)->toBe('pending');
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $payment->id]);

    $this->travel(61)->seconds();
    $this->post($check)->assertRedirect($status);
    $this->get($status)->assertSee('Vào học ngay')->assertDontSee($check);
    $this->post($check)->assertRedirect($status);
    Http::assertSentCount(2);
    expect($order->payments()->sole()->verification_source)->toBe('query');
});

test('an admin check reports the verified VNPAY outcome and never starts another charge', function (
    string $result, string $message, bool $settled
): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::response(
        vnpayQueryResponse($payment, ['vnp_TransactionStatus' => $result])
    )]);

    Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->callAction(TestAction::make('check_vnpay')->table($payment))->assertNotified($message);
    Livewire::withQueryParams(['group' => 'resolved'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$payment])->mountAction(TestAction::make('evidence')->table($payment))
        ->assertMountedActionModalSee(['Truy vấn VNPAY', $settled ? 'Thanh toán thành công' : 'Thanh toán thất bại']);
    expect($order->payments()->count())->toBe(1)
        ->and($payment->grant()->exists())->toBe($settled)
        ->and($payment->allocation()->exists())->toBe($settled);
    Http::assertSentCount(1);
})->with([
    ['00', 'VNPAY xác nhận thanh toán thành công.', true],
    ['02', 'VNPAY xác nhận thanh toán thất bại.', false],
]);

test('admins can follow an overdue alert and verify a payment without bypassing late settlement review', function (): void {
    $admin = User::factory()->admin()->create();
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    $other = vnpayAttempt(vnpayOrder());
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::sequence()
        ->pushStatus(503)->push(vnpayQueryResponse($payment))]);
    $this->travel(24)->hours();
    Livewire::actingAs($admin)->test('admin-alert-list')->assertDontSeeText('VNPAY chờ quá 24 giờ');
    $this->travel(1)->minutes();
    Livewire::test('admin-alert-list')->assertSeeText('VNPAY chờ quá 24 giờ')
        ->assertSeeText($order->order_number)->call('markRead', 'payment_wait', $payment->id)->assertSeeText('Đã đọc');
    Livewire::test(VnpayPayments::class)->filterTable('overdue')
        ->assertCanSeeTableRecords([$payment])->assertCanNotSeeTableRecords([$other]);
    $page = Livewire::withQueryParams(['transaction' => $payment->provider_order_id])->test(VnpayPayments::class)
        ->assertCanSeeTableRecords([$payment])->assertCanNotSeeTableRecords([$other]);
    $check = TestAction::make('check_vnpay')->table($payment);
    $page->callAction($check)->assertNotified('Chưa có kết quả mới từ VNPAY.')->callAction($check);
    Http::assertSentCount(1);
    expect($payment->refresh()->status)->toBe('processing');
    $this->travel(61)->seconds();
    $page->callAction($check)->assertNotified('Đã xác minh thanh toán. Cần đối soát giao dịch.');
    Http::assertSentCount(2);
    expect($order->refresh()->status)->toBe('expired')->and($payment->grant()->exists())->toBeFalse();
    Livewire::test('admin-alert-list')->assertDontSeeText('VNPAY chờ quá 24 giờ')
        ->assertSeeText('VNPAY cần đối soát')->assertSeeText('1 thông báo chưa đọc');
});

test('a payout stays reserved until a verified query confirms its final result', function (
    string $transactionStatus, string $ipnCode, string $payoutStatus, int $balance, string $available
): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $wallet = app(InstructorPayoutAccount::class)->activateDemoWallet($order->instructor);
    $payouts = app(ManageInstructorPayouts::class);
    $payout = $payouts->create($admin, $order->instructor, [
        'request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX,
    ]);
    $payouts->startVnpay($admin, $payout, '127.0.0.1');
    $fields = [
        'vnp_TxnRef' => str_replace('-', '', $payout->payout_number), 'vnp_TransactionNo' => '12345678',
        'vnp_Amount' => '500000', 'vnp_OrderInfo' => 'Chi tra demo giang vien '.$payout->id,
        'vnp_TransactionStatus' => $transactionStatus,
    ];
    $result = vnpayQueryResponse($payment, $fields);
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::sequence()
        ->push(vnpayQueryResponse($payment, [...$fields, 'vnp_Amount' => '100']))
        ->push([...$result, 'vnp_SecureHash' => str_repeat('0', 128)])
        ->push($result)]);

    Livewire::actingAs(User::factory()->admin()->create())->test(ViewPayout::class, ['record' => $payout->id])
        ->assertActionHidden('check_vnpay');
    $page = Livewire::actingAs($admin)->test(ViewPayout::class, ['record' => $payout->id]);
    $page->callAction('check_vnpay')->callAction('check_vnpay');
    Http::assertSentCount(1);
    $this->travel(61)->seconds();
    $page->callAction('check_vnpay');
    expect($payout->refresh()->status)->toBe('processing');
    expect(app(InstructorRevenueSummary::class)->calculate($order->instructor)['pending_payout'])->toBe('5000');
    expect((int) $wallet->balance())->toBe(0);

    $this->travel(2)->minutes();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request['vnp_TxnRef'] === $fields['vnp_TxnRef']
        && $request['vnp_TransactionDate'] === '20500301080000');
    $this->assertDatabaseHas('payment_notifications', [
        'payout_id' => $payout->id, 'payment_id' => null, 'source' => 'query', 'processing_status' => 'applied',
    ]);
    Livewire::withQueryParams(['group' => 'payout_history'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$payout])->mountAction(TestAction::make('evidence')->table($payout))
        ->assertMountedActionModalSee(['Truy vấn VNPAY', Payout::STATUS_LABELS[$payoutStatus]]);
    $ipn = vnpayIpn($payment, [...$fields, 'vnp_ResponseCode' => $ipnCode]);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '02');
    expect($payout->refresh()->status)->toBe($payoutStatus);
    expect((int) $wallet->balance())->toBe($balance);
    expect(app(InstructorRevenueSummary::class)->calculate($order->instructor))
        ->toMatchArray(['available' => $available, 'pending_payout' => '0']);
})->with([
    'success credits the wallet only once' => ['00', '00', 'succeeded', 5000, '344304'],
    'failure releases the reservation without crediting the wallet' => ['02', '24', 'failed', 0, '349304'],
]);

test('only a matching verified query settles a late payout and clears its renewed alert', function (): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $wallet = app(InstructorPayoutAccount::class)->activateDemoWallet($order->instructor);
    $payouts = app(ManageInstructorPayouts::class);
    $payout = $payouts->create($admin, $order->instructor, [
        'request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX,
    ]);
    $payouts->startVnpay($admin, $payout, '127.0.0.1');
    $this->travel(25)->hours();
    Livewire::actingAs($admin)->test('admin-alert-list')->assertSeeText($payout->payout_number)
        ->call('markRead', 'payout', $payout->id)->assertSeeText('Đã đọc');
    $payouts->cancel($admin, $payout, 'Đã kiểm tra');
    $fields = [
        'vnp_TxnRef' => $payout->vnpayReference(), 'vnp_TransactionNo' => '12345678',
        'vnp_Amount' => '500000', 'vnp_OrderInfo' => 'Chi tra demo giang vien '.$payout->id,
    ];
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment, $fields));
    $this->getJson($ipn)->assertJsonPath('RspCode', '99');
    Livewire::test('admin-alert-list')->assertSeeText($payout->payout_number)->assertDontSeeText('Đã đọc');
    Http::fake(['https://sandbox.vnpayment.vn/merchant_webapi/api/transaction' => Http::sequence()
        ->push(vnpayQueryResponse($payment, [...$fields, 'vnp_TransactionNo' => '99999']))
        ->push(vnpayQueryResponse($payment, $fields))]);
    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])->assertSeeText('Lý do cần đối soát');
    $page->callAction('check_vnpay');
    expect($payout->refresh()->status)->toBe('unknown')->and((int) $wallet->balance())->toBe(0);
    $this->travel(61)->seconds();
    $check = TestAction::make('check_vnpay')->table($payout);
    $this->actingAs(User::factory()->admin()->create());
    Livewire::withQueryParams(['group' => 'payout'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$payout])->assertActionHidden($check);
    $this->actingAs($admin);
    Livewire::withQueryParams(['group' => 'payout'])->test(ReconciliationCenter::class)
        ->callAction($check)->assertNotified('Đã xác nhận chi trả vào ví demo.')->assertCanNotSeeTableRecords([$payout]);
    Livewire::withQueryParams(['group' => 'payout_history'])->test(ReconciliationCenter::class)
        ->mountAction(TestAction::make('evidence')->table($payout))
        ->assertMountedActionModalSee(['VNPAY báo thành công sau khi đóng lệnh', 'Xác nhận chi trả', '12345678']);
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    expect($payout->refresh()->status)->toBe('succeeded')->and((int) $wallet->balance())->toBe(5000);
    Livewire::test('admin-alert-list')->assertDontSeeText($payout->payout_number);
    Http::assertSentCount(2);
});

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
    expect($payment->last_vnpay_check_at)->not->toBeNull()->and($payment->vnpay_check_issue)->not->toBeEmpty();

    $this->travel(10)->minutes();
    $this->artisan('payments:vnpay-reconcile')->assertSuccessful();
    Http::assertSentCount(2);
    expect($payment->refresh()->status)->toBe('succeeded');
    expect($payment->vnpay_check_issue)->toBeNull();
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
