<?php

use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Models\DemoWallet;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use App\Services\InstructorPayoutAccount;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 11, 30));
    config([
        'services.vnpay.tmn_code' => 'TESTLN01',
        'services.vnpay.hash_secret' => 'test-payout-key',
        'services.vnpay.callback_base_url' => 'https://learnova.example.test',
    ]);
});

/** @return array{User, User} */
function vnpayPayoutWithoutWallet(): array
{
    $models = modelFixture('FinancialAdjustment')['models'];
    $models['FinancialAdjustment']->forceFill(['kind' => 'manual', 'instructor_delta' => 10000, 'basis_delta' => 10000])->save();

    return [$models['Admin'], $models['Instructor']];
}

/** @return array{User, User, DemoWallet} */
function vnpayPayoutRecipients(): array
{
    [$admin, $instructor] = vnpayPayoutWithoutWallet();

    return [$admin, $instructor, app(InstructorPayoutAccount::class)->activateDemoWallet($instructor)];
}

/** @param array<string, string> $overrides
 * @return array<string, string>
 */
function vnpayPayoutIpn(Payout $payout, array $overrides = []): array
{
    $fields = [
        'vnp_TmnCode' => 'TESTLN01', 'vnp_TxnRef' => str_replace('-', '', $payout->payout_number),
        'vnp_OrderInfo' => 'Chi tra demo giang vien '.$payout->id, 'vnp_Amount' => '500000',
        'vnp_BankCode' => 'NCB', 'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00',
        'vnp_TransactionNo' => '10000'.$payout->id, ...$overrides,
    ];
    ksort($fields);

    return [...$fields, 'vnp_SecureHash' => hash_hmac('sha512', http_build_query($fields), 'test-payout-key')];
}

test('Railway sandbox lets an admin start a VNPAY payout for an instructor with only a bank account', function (string $callback): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config([
        'app.url' => 'http://localhost',
        'services.vnpay.allow_sandbox_in_production' => true,
        'services.vnpay.callback_base_url' => $callback,
        'services.vnpay.railway_public_domain' => 'learnova.up.railway.app',
        'services.payouts.source_accounts.sandbox' => 'demo-bank-source',
    ]);
    [$admin, $instructor] = vnpayPayoutWithoutWallet();
    app(InstructorPayoutAccount::class)->save($instructor, [
        'bank_name' => 'Ngân hàng minh họa', 'account_number' => '00001234', 'account_holder' => $instructor->name,
    ]);
    $bankAccount = $instructor->refresh()->payout_account;

    $page = Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->mountAction('create_payout')
        ->assertMountedActionModalSee(['demo-bank-source', 'Thẻ thử nghiệm VNPAY'])
        ->set('mountedActions.0.data.channel_account', Payout::VNPAY_SANDBOX)
        ->assertMountedActionModalSee('Ví demo sẽ được tạo khi lập lệnh chi trả.')
        ->assertMountedActionModalDontSee('Ngân hàng minh họa');
    $this->assertDatabaseMissing('demo_wallets', ['instructor_id' => $instructor->id]);

    $page->set('mountedActions.0.data.amount', '5000')->callMountedAction()
        ->assertHasNoActionErrors()->assertNotified('Đã tạo lệnh chi trả.');
    $wallet = $instructor->demoWallet()->sole();
    $payout = $instructor->payouts()->sole();
    expect($payout->destination_snapshot)->toBe(['wallet_code' => $wallet->code]);
    expect($instructor->refresh()->payout_account)->toBe($bankAccount);
    expect((int) $wallet->balance())->toBe(0);

    Livewire::test(ViewPayout::class, ['record' => $payout->id])->mountAction('pay_vnpay')
        ->assertRedirect($payout->refresh()->vnpay_checkout_url);
    parse_str(parse_url($payout->vnpay_checkout_url, PHP_URL_QUERY), $checkout);
    expect($checkout['vnp_ReturnUrl'])->toBe('https://learnova.up.railway.app/admin/revenue/payouts/'.$payout->id);
    $this->getJson(route('payments.vnpay.ipn', vnpayPayoutIpn($payout)))->assertJsonPath('RspCode', '00');
    expect((int) $wallet->balance())->toBe(5000);
})->with([
    'empty callback' => '',
    'Railway public domain without a scheme' => 'learnova.up.railway.app',
    'pasted HTTPS URL with surrounding whitespace' => " https://learnova.up.railway.app/\r\n",
]);

test('admins see which VNPAY setting blocks a payout before any funds are reserved', function (string $setting, ?string $value, string $message): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config([
        'services.vnpay.allow_sandbox_in_production' => true,
        'services.vnpay.railway_public_domain' => 'learnova.up.railway.app',
        'services.vnpay.'.$setting => $value,
    ]);
    [$admin, $instructor] = vnpayPayoutWithoutWallet();
    app(InstructorPayoutAccount::class)->save($instructor, [
        'bank_name' => 'ACB', 'account_number' => '0009876543', 'account_holder' => $instructor->name,
    ]);

    Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->mountAction('create_payout')
        ->set('mountedActions.0.data.channel_account', Payout::VNPAY_SANDBOX)
        ->assertMountedActionModalSee($message)
        ->assertMountedActionModalDontSee('test-payout-key')
        ->set('mountedActions.0.data.amount', '5000')->callMountedAction()
        ->assertNotified($message);

    $this->assertDatabaseMissing('demo_wallets', ['instructor_id' => $instructor->id]);
    $this->assertDatabaseMissing('payouts', ['instructor_id' => $instructor->id]);
})->with([
    'invalid merchant' => ['tmn_code', 'INVALID!', 'VNPAY_TMN_CODE phải gồm đúng 8 ký tự chữ hoặc số.'],
    'missing signing key' => ['hash_secret', null, 'Chưa cấu hình VNPAY_HASH_SECRET.'],
    'insecure callback' => ['callback_base_url', 'http://learnova.up.railway.app', 'Hãy đặt VNPAY_CALLBACK_BASE_URL thành địa chỉ HTTPS công khai của ứng dụng.'],
    'different bare domain' => ['callback_base_url', 'other.example.test', 'Hãy đặt VNPAY_CALLBACK_BASE_URL thành địa chỉ HTTPS công khai của ứng dụng.'],
    'callback with query' => ['callback_base_url', 'https://learnova.up.railway.app/?test=1', 'VNPAY_CALLBACK_BASE_URL không được chứa thông tin đăng nhập, chuỗi truy vấn hoặc dấu #.'],
]);

test('the admin payment page identifies missing VNPAY settings without exposing the configured URL', function (): void {
    config([
        'services.vnpay.tmn_code' => null,
        'services.vnpay.callback_base_url' => 'https://learnova.example.test/?token=private-value',
    ]);

    $this->actingAs(User::factory()->admin()->create())->get(VnpayPayments::getUrl(panel: 'admin'))
        ->assertSee('Chưa cấu hình VNPAY_TMN_CODE.')
        ->assertSee('VNPAY_CALLBACK_BASE_URL')
        ->assertDontSee('private-value')
        ->assertDontSee('test-payout-key');
});

test('a blank callback uses the configured HTTPS app URL and trims the merchant code', function (): void {
    config([
        'app.url' => 'https://learnova.example.test',
        'services.vnpay.callback_base_url' => '  ',
        'services.vnpay.railway_public_domain' => 'learnova.up.railway.app',
        'services.vnpay.tmn_code' => " TESTLN01\n",
    ]);
    [$admin, $instructor] = vnpayPayoutRecipients();
    $service = app(ManageInstructorPayouts::class);

    $payout = $service->create($admin, $instructor, [
        'request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX,
    ]);
    $url = $service->startVnpay($admin, $payout, '127.0.0.1');

    parse_str(parse_url($url, PHP_URL_QUERY), $checkout);
    expect($checkout['vnp_TmnCode'])->toBe('TESTLN01')
        ->and($checkout['vnp_ReturnUrl'])->toBe('https://learnova.example.test/admin/revenue/payouts/'.$payout->id);
});

test('a rejected payout leaves the instructor without a new demo wallet or reserved funds', function (): void {
    [$admin, $instructor] = vnpayPayoutWithoutWallet();
    $service = app(ManageInstructorPayouts::class);
    $data = ['request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX];

    expect(fn () => $service->create($admin, $instructor, $data))->toThrow(DomainException::class, 'chưa kích hoạt');
    app(InstructorPayoutAccount::class)->save($instructor, [
        'bank_name' => 'ACB', 'account_number' => '0009876543', 'account_holder' => $instructor->name,
    ]);
    expect(fn () => $service->create($admin, $instructor, [...$data, 'channel_account' => DemoWallet::PLATFORM]))
        ->toThrow(DomainException::class, 'chưa kích hoạt');
    expect(fn () => $service->create($admin, $instructor, [...$data, 'amount' => '10005']))
        ->toThrow(DomainException::class, 'vượt số dư');

    $this->assertDatabaseMissing('demo_wallets', ['instructor_id' => $instructor->id]);
    $this->assertDatabaseMissing('payouts', ['instructor_id' => $instructor->id]);
});

test('admin card checkout credits only the instructor wallet once after a verified payout IPN', function (): void {
    Notification::fake();
    [$admin, $instructor, $wallet] = vnpayPayoutRecipients();
    $platform = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = $platform->balance();
    $orders = Order::count();
    $payments = Payment::count();
    $allocations = RevenueAllocation::count();
    $data = ['request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX];
    Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->callAction('create_payout', data: $data)->assertHasNoActionErrors();
    $payout = $instructor->payouts()->sole();
    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])
        ->assertActionHidden('confirm_payout')->assertActionHidden('send_confirmation_code')
        ->mountAction('pay_vnpay');
    $url = $payout->refresh()->vnpay_checkout_url;
    $page->assertRedirect($url);
    Notification::assertNothingSent();
    expect(parse_url($url, PHP_URL_HOST))->toBe('sandbox.vnpaytest.vn');
    parse_str(parse_url($url, PHP_URL_QUERY), $request);
    $signature = $request['vnp_SecureHash'];
    unset($request['vnp_SecureHash']);
    expect($signature)->toBe(hash_hmac('sha512', http_build_query($request), 'test-payout-key'));
    expect($request['vnp_Amount'])->toBe('500000')
        ->and($request['vnp_TxnRef'])->toBe(str_replace('-', '', $payout->payout_number))
        ->and($request['vnp_ReturnUrl'])->toBe('https://learnova.example.test/admin/revenue/payouts/'.$payout->id);
    Livewire::test(ViewPayout::class, ['record' => $payout->id])->mountAction('pay_vnpay')->assertRedirect($url);
    expect(fn () => app(ManageInstructorPayouts::class)->cancel($admin, $payout, 'Cancel'))->toThrow(DomainException::class);
    $ipn = vnpayPayoutIpn($payout);
    $this->get('/admin/revenue/payouts/'.$payout->id.'?'.http_build_query($ipn))->assertOk();
    expect($payout->refresh()->status)->toBe('processing')->and((int) $wallet->balance())->toBe(0);
    $this->getJson(route('payments.vnpay.ipn', [...$ipn, 'vnp_Amount' => '1']))->assertJsonPath('RspCode', '97');
    $this->getJson(route('payments.vnpay.ipn', vnpayPayoutIpn($payout, ['vnp_Amount' => '1'])))->assertJsonPath('RspCode', '04');
    $this->getJson(route('payments.vnpay.ipn', vnpayPayoutIpn($payout, ['vnp_TmnCode' => 'OTHER001'])))->assertJsonPath('RspCode', '97');
    expect((int) $wallet->balance())->toBe(0);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '00');
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '02');
    $this->getJson(route('payments.vnpay.ipn', vnpayPayoutIpn($payout, ['vnp_TransactionNo' => '999'])))->assertJsonPath('RspCode', '99');
    expect($payout->refresh()->status)->toBe('succeeded')->and($payout->external_reference)->toBe($ipn['vnp_TransactionNo']);
    expect((int) $wallet->balance())->toBe(5000)->and($platform->balance())->toBe($openingBalance);
    expect(Order::count())->toBe($orders)->and(Payment::count())->toBe($payments)->and(RevenueAllocation::count())->toBe($allocations);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))->toMatchArray(['paid' => '5000', 'available' => '5004', 'earned' => '10004']);
    $this->assertDatabaseHas('payment_notifications', ['payout_id' => $payout->id, 'payment_id' => null, 'processing_status' => 'applied']);
});

test('a late VNPAY success restores the hold on a closed payout exactly once', function (string $closedStatus): void {
    [$admin, $instructor, $wallet] = vnpayPayoutRecipients();
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, ['request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX]);
    $ipn = vnpayPayoutIpn($payout);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '99');
    expect(fn () => $service->startVnpay($instructor, $payout, '127.0.0.1'))->toThrow(AuthorizationException::class);
    $service->startVnpay($admin, $payout, '127.0.0.1');
    if ($closedStatus === 'failed') {
        $failed = vnpayPayoutIpn($payout, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']);
        $this->getJson(route('payments.vnpay.ipn', $failed))->assertJsonPath('RspCode', '00');
    } else {
        $this->travel(61)->minutes();
        $service->cancel($admin, $payout, 'Chưa thanh toán');
    }
    expect($payout->refresh()->status)->toBe($closedStatus);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('10004');
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '99');
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '99');
    expect($payout->refresh()->failure_reason)->toContain('Cần đối soát');
    expect($payout->status)->toBe('unknown')->and($payout->canCancel())->toBeFalse()
        ->and($payout->external_reference)->toBe($ipn['vnp_TransactionNo']);
    expect((int) $wallet->balance())->toBe(0);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))->toMatchArray(['available' => '5004', 'pending_payout' => '5000']);
    expect($payout->auditLogs()->where('action', 'payout.late_success')->sole()->from_status)->toBe($closedStatus);
    expect(fn () => $service->create($admin, $instructor, [
        'request_key' => (string) Str::uuid(), 'amount' => '6000', 'channel_account' => Payout::VNPAY_SANDBOX,
    ]))->toThrow(DomainException::class, 'vượt số dư');
})->with(['failed', 'cancelled']);

test('payout card checkout requires a sandbox configuration and supported amount', function (): void {
    [$admin, $instructor] = vnpayPayoutRecipients();
    $service = app(ManageInstructorPayouts::class);
    $data = ['request_key' => (string) Str::uuid(), 'amount' => '4999', 'channel_account' => Payout::VNPAY_SANDBOX];
    expect(fn () => $service->create($admin, $instructor, $data))->toThrow(DomainException::class, '5.000');
    $data['amount'] = '5000';
    $this->app->detectEnvironment(fn (): string => 'production');
    expect(fn () => $service->create($admin, $instructor, $data))->toThrow(DomainException::class, 'thử nghiệm');
    $this->app->detectEnvironment(fn (): string => 'testing');
    config(['services.vnpay.hash_secret' => '']);
    expect(fn () => $service->create($admin, $instructor, $data))->toThrow(DomainException::class, 'cấu hình');
    expect($instructor->payouts()->exists())->toBeFalse();
});

test('a signed success held for a blocked instructor can be delivered again after review', function (): void {
    [$admin, $instructor, $wallet] = vnpayPayoutRecipients();
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, ['request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX]);
    $service->startVnpay($admin, $payout, '127.0.0.1');
    $this->travel(61)->minutes();
    expect(fn () => $service->startVnpay($admin, $payout, '127.0.0.1'))->toThrow(DomainException::class, 'đã đóng');
    expect($payout->refresh()->canCancel())->toBeTrue();

    $instructor->forceFill(['payouts_blocked' => true])->save();
    $ipn = vnpayPayoutIpn($payout);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '99');
    expect($payout->refresh()->status)->toBe('unknown')->and($payout->canCancel())->toBeFalse();
    expect((int) $wallet->balance())->toBe(0);

    $instructor->forceFill(['payouts_blocked' => false])->save();
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '00');
    expect($payout->refresh()->status)->toBe('succeeded')->and((int) $wallet->balance())->toBe(5000);
});
