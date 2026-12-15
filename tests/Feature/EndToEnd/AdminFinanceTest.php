<?php

use App\Filament\Instructor\Pages\InstructorRevenueOverview;
use App\Filament\Pages\CashFlowHistory;
use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Revenue\Pages\ListInstructorBalances;
use App\Filament\Resources\Revenue\Pages\ListPayouts;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Resources\Revenue\RevenuePolicyResource;
use App\Models\DemoWallet;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\PayoutConfirmationCode;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/Checkout.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    configureTestCheckout();
    config(['services.payouts.source_accounts.sandbox' => 'SOURCE-01']);
});

function verifiedCourseSale(User $admin, int $waitingDays = 0): Payment
{
    publishCheckoutPolicy($admin, $waitingDays);
    $payment = startCourseCheckout(User::factory()->create(), checkoutCourse());
    test()->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');

    return $payment->refresh();
}

function reserveInstructorBalance(User $admin, User $instructor, string $channel): Payout
{
    $balance = Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id]);
    $balance->mountAction('create_payout')
        ->set('mountedActions.0.data.channel_account', $channel)
        ->callAction(TestAction::make('use_available')->schemaComponent('amount'))
        ->assertActionDataSet(['amount' => '245000'])
        ->callMountedAction()->assertHasNoActionErrors();
    $balance->assertNotified('Đã tạo lệnh chi trả.');
    $payout = $instructor->payouts()->where('status', 'requested')->sole();
    $balance->assertRedirect(PayoutResource::getUrl('view', ['record' => $payout]));
    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])->assertActionHidden('create_payout');

    return $payout;
}

test('an instructor receives the sale in their demo wallet only after the waiting period and admin confirmation', function (): void {
    $admin = User::factory()->admin()->create();
    $sale = verifiedCourseSale($admin, 7);
    $instructor = $sale->order->instructor;
    $platform = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $opening = (int) $platform->balance();
    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)
        ->callAction('activate_demo_wallet')->assertNotified('Đã kích hoạt ví demo.');

    Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->assertSeeText('245.000 ₫')->assertActionHidden('create_payout');
    $this->travel(7)->days();
    Livewire::test(ListInstructorBalances::class)->searchTable($instructor->email)
        ->assertCanSeeTableRecords([$instructor])->assertSeeText('245.000 ₫');
    $payout = reserveInstructorBalance($admin, $instructor, DemoWallet::PLATFORM);
    Notification::fake();
    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])->callAction('send_confirmation_code');
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $page->callAction('confirm_payout', data: ['code' => $code])
        ->assertNotified('Đã xác nhận chi trả thành công.')->assertActionHidden('confirm_payout');

    expect((int) $platform->balance())->toBe($opening - 245000);
    expect((int) $instructor->demoWallet()->sole()->balance())->toBe(245000);
    $this->assertDatabaseHas('payout_items', ['payout_id' => $payout->id, 'allocation_id' => $sale->allocation->id, 'amount' => 245000]);
    Livewire::withoutLazyLoading();
    $this->get(CashFlowHistory::getUrl())->assertSee([$sale->provider_transaction_id, $payout->payout_number, 'Đã chi trả']);
    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)->assertSeeText('Số dư mô phỏng 245.000 ₫');
});

test('a cancelled bank transfer releases the sale for a replacement with a downloadable receipt', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $sale = verifiedCourseSale($admin);
    $instructor = $sale->order->instructor;
    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)->callAction('payout_account', data: [
        'bank_name' => 'ACB', 'account_number' => '0009876543', 'account_holder' => 'Nguyen An',
    ])->assertHasNoActionErrors()->assertNotified('Đã lưu tài khoản nhận tiền.');

    $cancelled = reserveInstructorBalance($admin, $instructor, 'SOURCE-01');
    Notification::fake();
    Livewire::test(ViewPayout::class, ['record' => $cancelled->id])
        ->callAction('request_bank_reconciliation')
        ->mountAction('cancel_after_bank_review')
        ->callAction(TestAction::make('send_cancellation_code')->schemaComponent('code'))
        ->setActionData([
            'reason' => 'Đối chiếu sao kê, chưa chuyển tiền.',
            'verified_unpaid' => true,
            'code' => Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code,
        ])->callMountedAction()
        ->assertNotified('Đã hủy lệnh và giải phóng số dư đang giữ.');
    $this->assertDatabaseHas('payouts', ['id' => $cancelled->id, 'status' => 'cancelled']);
    $replacement = reserveInstructorBalance($admin, $instructor, 'SOURCE-01');
    Notification::fake();
    $page = Livewire::test(ViewPayout::class, ['record' => $replacement->id])
        ->callAction('start_bank_transfer')->callAction('send_confirmation_code');
    $notice = Notification::sent($admin, PayoutConfirmationCode::class)->sole();
    $page->mountAction('confirm_payout')
        ->set('mountedActions.0.data.external_reference', 'BANK-TRANSFER-01')
        ->set('mountedActions.0.data.code', $notice->code)
        ->set('mountedActions.0.data.evidence', UploadedFile::fake()->image('receipt.png'))
        ->callMountedAction()->assertNotified('Đã xác nhận chi trả thành công.');

    $this->assertDatabaseHas('payouts', ['id' => $replacement->id, 'status' => 'succeeded', 'confirmed_by' => $admin->id]);
    Storage::disk('local')->assertExists($replacement->refresh()->evidence_key);
    Livewire::test(ListPayouts::class)->filterTable('status', 'succeeded')->searchTable('BANK-TRANSFER-01')
        ->assertCanSeeTableRecords([$replacement])->assertCanNotSeeTableRecords([$cancelled]);
    Livewire::test(ViewPayout::class, ['record' => $replacement->id])->assertSeeText($sale->order->order_number)
        ->callAction('download_evidence')->assertFileDownloaded();
});

test('a VNPAY payout credits the instructor once without settling a second course sale', function (): void {
    $admin = User::factory()->admin()->create();
    $sale = verifiedCourseSale($admin);
    $instructor = $sale->order->instructor;
    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)
        ->callAction('activate_demo_wallet')->assertNotified('Đã kích hoạt ví demo.');
    $payout = reserveInstructorBalance($admin, $instructor, Payout::VNPAY_SANDBOX);
    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])->mountAction('pay_vnpay');
    $page->assertRedirect($payout->refresh()->vnpay_checkout_url);
    parse_str(parse_url($payout->vnpay_checkout_url, PHP_URL_QUERY), $request);
    expect($request['vnp_Amount'])->toBe('24500000');
    $fields = [
        'vnp_Amount' => $request['vnp_Amount'], 'vnp_BankCode' => 'NCB', 'vnp_OrderInfo' => $request['vnp_OrderInfo'],
        'vnp_ResponseCode' => '00', 'vnp_TmnCode' => $request['vnp_TmnCode'], 'vnp_TransactionNo' => '10000'.$payout->id,
        'vnp_TransactionStatus' => '00', 'vnp_TxnRef' => $request['vnp_TxnRef'],
    ];
    $fields['vnp_SecureHash'] = hash_hmac('sha512', http_build_query($fields), 'test-secret-key');
    $ipn = route('payments.vnpay.ipn', $fields);
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');

    expect((int) $instructor->demoWallet()->sole()->balance())->toBe(245000);
    $this->assertDatabaseHas('payment_notifications', ['payout_id' => $payout->id, 'payment_id' => null, 'processing_status' => 'applied']);
    $this->assertDatabaseHas('payouts', ['id' => $payout->id, 'status' => 'succeeded', 'external_reference' => $fields['vnp_TransactionNo']]);
    expect($sale->order->payments()->sole()->id)->toBe($sale->id);
    Livewire::withoutLazyLoading();
    $this->get(CashFlowHistory::getUrl())->assertSee([$fields['vnp_TransactionNo'], $sale->provider_transaction_id]);
});

test('an admin fills a policy gap and allocates an already paid order without granting access twice', function (): void {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    $payment = startCourseCheckout($student, checkoutCourse());
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
    $grant = $payment->grant()->sole();
    $action = TestAction::make('allocate_revenue')->table($payment);
    Livewire::actingAs($admin)->test(VnpayPayments::class)->callAction($action)
        ->assertNotified('Chưa có chính sách hiệu lực tại thời điểm thanh toán.');

    $this->get(RevenuePolicyResource::getUrl())->assertSee(RevenuePolicyResource::getUrl('create'));
    $policy = publishCheckoutPolicy($admin);
    $this->get(RevenuePolicyResource::getUrl('view', ['record' => $policy]))->assertSeeText($admin->name);
    Livewire::test(VnpayPayments::class)->callAction($action)->assertNotified('Đã phân bổ doanh thu.')->assertActionHidden($action);
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');

    $this->assertDatabaseHas('revenue_allocations', ['policy_id' => $policy->id, 'payment_id' => $payment->id, 'instructor_amount' => 245000]);
    expect($student->enrollments()->sole()->id)->toBe($grant->enrollment_id);
});

test('an external refund clears a late charge so the student can start a new checkout', function (): void {
    $student = User::factory()->create();
    $course = checkoutCourse();
    $payment = startCourseCheckout($student, $course);
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->travel(60)->minutes();
    $this->get(route('orders.payment.show', $payment->order->order_number))->assertSee('Đã hết hạn');
    $this->post(route('orders.payment.vnpay', $payment->order->order_number))->assertSessionHasErrors('payment');
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');

    Livewire::actingAs(User::factory()->admin()->create())->test(VnpayPayments::class)
        ->callAction(TestAction::make('record_external_refund')->table($payment), ['reference' => 'REFUND-123'])
        ->assertNotified('Đã ghi nhận hoàn tiền bên ngoài.');
    $this->get(OrderResource::getUrl('view', ['record' => $payment->order]))->assertSeeText('REFUND-123');
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $payment->id]);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
    $retry = startCourseCheckout($student, $course);
    expect($retry->order_id)->not->toBe($payment->order_id);
});
