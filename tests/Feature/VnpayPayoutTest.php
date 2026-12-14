<?php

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

/** @return array{User, User, DemoWallet} */
function vnpayPayoutRecipients(): array
{
    $models = modelFixture('FinancialAdjustment')['models'];
    $models['FinancialAdjustment']->forceFill(['kind' => 'manual', 'instructor_delta' => 10000, 'basis_delta' => 10000])->save();

    return [$models['Admin'], $models['Instructor'], app(InstructorPayoutAccount::class)->activateDemoWallet($models['Instructor'])];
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

test('a verified failure releases reserved earnings and a late success is flagged for reconciliation', function (): void {
    [$admin, $instructor, $wallet] = vnpayPayoutRecipients();
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, ['request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX]);
    $ipn = vnpayPayoutIpn($payout);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '99');
    expect(fn () => $service->startVnpay($instructor, $payout, '127.0.0.1'))->toThrow(AuthorizationException::class);
    $service->startVnpay($admin, $payout, '127.0.0.1');
    $failed = vnpayPayoutIpn($payout, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']);
    $this->getJson(route('payments.vnpay.ipn', $failed))->assertJsonPath('RspCode', '00');
    expect($payout->refresh()->status)->toBe('failed');
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '99');
    expect($payout->refresh()->failure_reason)->toContain('Cần đối soát');
    expect((int) $wallet->balance())->toBe(0)->and(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('10004');
});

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
