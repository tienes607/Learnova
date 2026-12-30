<?php

use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Revenue\Pages\CreateRevenuePolicy;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Support\PaymentDisplayStatus;
use App\Filament\Support\RevenueReportMetrics;
use App\Filament\Widgets\EnrollmentCoursesTableWidget;
use App\Filament\Widgets\RevenueAllocationsHistoryTableWidget;
use App\Filament\Widgets\TopRevenueCoursesWidget;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\DemoWallet;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\DecisionNotification;
use App\Notifications\PayoutConfirmationCode;
use App\Services\InstructorPayoutAccount;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use App\Services\PublishRevenuePolicy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Support/VnpayPurchase.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo('2050-03-01 01:00:00');
    config([
        'services.vnpay.tmn_code' => 'TESTLN01',
        'services.vnpay.hash_secret' => 'test-secret-key',
        'services.vnpay.callback_base_url' => 'https://learnova.example.test',
    ]);
});

test('an explicitly enabled Railway sandbox carries a signed purchase through to the instructor wallet', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config([
        'app.url' => 'http://localhost',
        'services.vnpay.callback_base_url' => '',
        'services.vnpay.railway_public_domain' => 'learnova.up.railway.app',
        'services.vnpay.allow_sandbox_in_production' => true,
        'course-basic.enabled' => true,
    ]);
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $instructor = $order->instructor;
    $this->actingAs($order->buyer)->withSession(['_token' => 'csrf'])
        ->post(route('orders.payment.vnpay', $order->order_number), ['_token' => 'csrf'])->assertStatus(303);
    $payment = $order->payments()->sole();
    parse_str(parse_url($payment->pay_url, PHP_URL_QUERY), $checkout);
    expect($checkout['vnp_ReturnUrl'])->toBe('https://learnova.up.railway.app/orders/'.$order->order_number.'/payment');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $this->get(route('orders.payment.show', $order->order_number))->assertSee('Vào học ngay');

    $this->actingAs($instructor)->get(route('instructor.payouts.index'))
        ->assertSee('Kích hoạt ví demo')->assertSee('349.304 ₫');
    $this->withSession(['_token' => 'csrf'])->post(route('instructor.demo-wallet.activate'), ['_token' => 'csrf'])
        ->assertSessionHas('status', 'Đã kích hoạt ví demo.');
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, [
        'request_key' => (string) Str::uuid(), 'amount' => '5000', 'channel_account' => Payout::VNPAY_SANDBOX,
    ]);
    $service->startVnpay($admin, $payout, '127.0.0.1');
    $ipn = vnpayIpn($payment, [
        'vnp_TxnRef' => str_replace('-', '', $payout->payout_number),
        'vnp_Amount' => '500000', 'vnp_TransactionNo' => '987654321', 'vnp_OrderInfo' => 'Chi tra demo giang vien '.$payout->id,
    ]);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '00');
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '02');

    expect($instructor->notifications()->where('type', DecisionNotification::class)->count())->toBe(1);

    expect(app(InstructorRevenueSummary::class)->calculate($instructor))
        ->toMatchArray(['earned' => '349304', 'paid' => '5000', 'available' => '344304', 'pending_payout' => '0']);
    $this->get(route('instructor.payouts.index', ['tab' => 'payouts', 'course_id' => $order->course_id]))
        ->assertSee($payout->payout_number)->assertSee('5.000 ₫')->assertSee($payment->refresh()->provider_transaction_id);
    $this->get(route('instructor.payouts.index'))->assertSee('Đã chi một phần')->assertSee($order->order_number);
    $this->actingAs($admin)->get(VnpayPayments::getUrl(panel: 'admin'))
        ->assertSee('https://learnova.up.railway.app/payments/vnpay/ipn')->assertDontSee('test-secret-key');

    config(['services.vnpay.allow_sandbox_in_production' => false]);
    $this->actingAs($instructor)->get(route('instructor.payouts.index', ['tab' => 'payouts']))
        ->assertSee('Chưa có lệnh chi trả.')->assertDontSee($payout->payout_number)->assertDontSee('Ví demo');
    $this->get(route('instructor.payouts.index'))->assertSee('Chưa có khoản doanh thu được chia.')->assertDontSee($order->order_number);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))
        ->toMatchArray(['earned' => '0', 'paid' => '0', 'available' => '0']);
});

test('production never grants course access through an unconfigured sandbox', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->get(route('orders.payment.show', $order->order_number))
        ->assertDontSee('Thanh toán bằng VNPAY');
    $payment = vnpayAttempt($order);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '99');

    expect($order->refresh()->status)->toBe('pending');
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $payment->id]);
});

test('a late success on the first attempt cannot double count a purchase settled by a retry', function (): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => now()->toDateTimeString(), 'instructor_share_pct' => 70, 'waiting_period_days' => 7,
    ]);
    $buyer = User::factory()->create();
    $course = Course::factory()->create(['price' => 490000, 'sale_price' => 350000]);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();
    $key = $this->actingAs($buyer)->get(route('catalog.courses.show', $course))->viewData('checkoutKey');
    $this->post(route('orders.store', $course), ['checkout_key' => $key])->assertSessionHasNoErrors();
    $order = $buyer->orders()->sole();
    $checkout = route('orders.payment.vnpay', $order->order_number);
    $this->post($checkout)->assertStatus(303);
    $first = $order->payments()->sole();
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($first, [
        'vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02',
    ])))->assertJsonPath('RspCode', '00');
    $this->get(route('orders.index'))->assertSeeText('Thanh toán thất bại.');

    $course->update(['sale_price' => null]);
    $this->post($checkout)->assertStatus(303);
    $retry = $order->payments()->whereKeyNot($first->id)->sole();
    $payload = vnpayIpn($retry, ['vnp_Amount' => '35000000']);
    $this->get(route('orders.payment.show', ['order' => $order->order_number, ...$payload]))
        ->assertSeeText('Đang xử lý thanh toán.');
    $this->assertDatabaseMissing('enrollments', ['user_id' => $buyer->id, 'course_id' => $course->id]);
    $this->getJson(route('payments.vnpay.ipn', $payload))->assertJsonPath('RspCode', '00');
    $lateSuccess = vnpayIpn($first);
    $this->getJson(route('payments.vnpay.ipn', $lateSuccess))->assertJsonPath('RspCode', '00');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'settled_payment_id' => $retry->id, 'status' => 'paid']);
    $this->assertDatabaseHas('payments', ['id' => $first->id, 'status' => 'succeeded', 'reconciliation_status' => 'required']);
    expect(app(RevenueReportMetrics::class)->checkoutFunnel(now()->startOfDay(), now()->endOfDay()))
        ->toMatchArray(['orders' => 1, 'started' => 1, 'paid' => 1, 'granted' => 1]);
    $this->get(route('orders.index'))->assertSeeTextInOrder([$order->order_number, 'Đã thanh toán', 'Thanh toán thành công.'])
        ->assertDontSeeText('Thanh toán thất bại.');
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $first->id]);
    $this->assertDatabaseHas('enrollment_grants', [
        'enrollment_id' => $buyer->enrollments()->sole()->id, 'payment_id' => $retry->id, 'granted_revision_id' => $revision->id,
    ]);
    Livewire::actingAs($admin)->test(ListOrders::class)->searchTable($order->order_number)
        ->assertTableColumnStateSet('payment_status', PaymentDisplayStatus::Succeeded, $order);
    Livewire::test(VnpayPayments::class)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Processing, $first)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Succeeded, $retry)
        ->filterTable('needs_reconciliation')->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$retry]);
    $filters = ['pageFilters' => ['startDate' => '2050-03-01', 'endDate' => '2050-03-01']];
    Livewire::withoutLazyLoading()->test(TopRevenueCoursesWidget::class, $filters)
        ->assertTableColumnStateSet('payment_count', 1, $course)
        ->assertTableColumnStateSet('payment_total', '350000.00', $course);
    Livewire::test(EnrollmentCoursesTableWidget::class, $filters)
        ->assertTableColumnStateSet('enrollments_count', 1, $course);
    $this->get(RevenueReportDetails::getUrl([
        'from' => '2050-03-01', 'until' => '2050-03-01 23:59:59.999999', 'type' => 'payments',
    ], panel: 'admin'))->assertSeeText($payload['vnp_TransactionNo'])->assertDontSeeText($lateSuccess['vnp_TransactionNo'])
        ->assertSee(route('filament.admin.resources.orders.view', $order), false);
});

test('partial payouts split the rounded share of a verified sale between paid and reserved funds', function (): void {
    $admin = User::factory()->admin()->create();
    Livewire::actingAs($admin)->test(CreateRevenuePolicy::class)->fillForm([
        'effective_from' => '2050-03-01 08:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 1,
    ])->call('create')->assertHasNoFormErrors();
    $order = vnpayOrder();
    $instructor = $order->instructor;
    $wallet = app(InstructorPayoutAccount::class)->activateDemoWallet($instructor);
    $platform = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = (int) $platform->balance();
    $payment = vnpayAttempt($order);
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $allocation = $payment->allocation()->sole();
    $this->assertDatabaseHas('revenue_allocations', [
        'id' => $allocation->id, 'instructor_amount' => '349304.00', 'eligible_at' => '2050-03-02 01:00:00',
    ]);
    $this->travelTo('2050-03-02 00:59:59');
    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])->assertActionHidden('create_payout');

    $this->travelTo('2050-03-02 01:00:00');
    Notification::fake();
    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->callAction('create_payout', data: [
            'request_key' => (string) Str::uuid(), 'channel_account' => DemoWallet::PLATFORM, 'amount' => '300000',
        ])->assertHasNoActionErrors()->assertRedirect();
    $payout = $instructor->payouts()->sole();
    $this->assertDatabaseHas('payout_items', ['payout_id' => $payout->id, 'allocation_id' => $allocation->id, 'amount' => '300000.00']);
    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])->callAction('send_confirmation_code');
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $page->callAction('confirm_payout', data: ['code' => $code])->assertHasNoActionErrors()
        ->assertNotified('Đã xác nhận chi trả thành công.');

    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->callAction('create_payout', data: [
            'request_key' => (string) Str::uuid(), 'channel_account' => DemoWallet::PLATFORM, 'amount' => '49304',
        ])->assertHasNoActionErrors()->assertRedirect();
    expect((int) $wallet->balance())->toBe(300000);
    expect((int) $platform->balance())->toBe($openingBalance + 199005);
    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])->assertActionHidden('create_payout');
    Livewire::withoutLazyLoading()->test(RevenueAllocationsHistoryTableWidget::class)
        ->assertTableColumnStateSet('instructor_amount', '349304.00', $allocation)
        ->assertTableColumnStateSet('paid_amount', '300000.00', $allocation)
        ->assertTableColumnStateSet('pending_amount', '49304.00', $allocation);
});

test('a failed allocation rolls back settlement and a redelivered IPN can finish the original purchase', function (): void {
    app(PublishRevenuePolicy::class)->publish(User::factory()->admin()->create(), [
        'effective_from' => now()->toDateTimeString(), 'instructor_share_pct' => 70, 'waiting_period_days' => 7,
    ]);
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment));
    Exceptions::fake();
    $failOnce = true;
    DB::connection()->beforeExecuting(function (string $sql) use (&$failOnce): void {
        if ($failOnce && str_starts_with($sql, 'insert into `revenue_allocations`')) {
            $failOnce = false;
            throw new QueryException('mysql', $sql, [], new RuntimeException('Allocation unavailable'));
        }
    });

    $this->getJson($ipn)->assertServerError();

    Exceptions::assertReported(QueryException::class);
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending', 'settled_payment_id' => null]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'verified_at' => null, 'provider_transaction_id' => null]);
    $this->assertDatabaseMissing('enrollments', ['course_id' => $order->course_id, 'user_id' => $order->user_id]);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);

    $this->travel(61)->minutes();
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'settled_payment_id' => $payment->id]);
    $this->assertDatabaseHas('enrollment_grants', ['payment_id' => $payment->id]);
    $this->assertDatabaseHas('revenue_allocations', ['payment_id' => $payment->id, 'basis_amount' => '499005.00']);
    expect($payment->notifications()->sole()->processing_status)->toBe('applied');
});
