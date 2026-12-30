<?php

use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/Checkout.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    configureTestCheckout();
});

test('a guest signs in to buy a course and both the student and admin see the same verified sale', function (): void {
    $admin = User::factory()->admin()->create();
    $policy = publishCheckoutPolicy($admin);
    $this->post(route('filament.admin.auth.logout'))->assertRedirect();
    $student = User::factory()->create(['password' => 'ValidPass123!']);
    $course = checkoutCourse();
    $detail = route('catalog.courses.show', $course);

    $this->get($detail)->assertSee(route('orders.store', $course));
    $this->post(route('orders.store', $course))->assertRedirectToRoute('login');
    $this->post(route('login.store'), ['email' => $student->email, 'password' => 'ValidPass123!'])
        ->assertRedirect($detail);
    $this->assertAuthenticatedAs($student);
    $confirmation = $this->get($detail)->assertSee('Xác nhận mua khóa học');
    $this->assertDatabaseMissing('orders', ['user_id' => $student->id]);

    $payment = startCourseCheckout($student, $course, $confirmation);
    $order = $payment->order;
    $this->assertDatabaseHas('orders', [
        'id' => $order->id, 'status' => 'pending', 'amount' => 350000, 'expires_at' => '2050-03-01 02:00:00',
    ]);
    parse_str(parse_url($payment->pay_url, PHP_URL_QUERY), $request);
    expect($request)->toMatchArray([
        'vnp_Amount' => '35000000', 'vnp_TxnRef' => $payment->provider_order_id,
        'vnp_ReturnUrl' => 'https://learnova.example.test/orders/'.$order->order_number.'/payment',
    ]);
    $course->update(['sale_price' => null]);
    $payload = vnpayIpn($payment);
    $status = route('orders.payment.show', $order->order_number);
    $this->get($status.'?'.http_build_query($payload))->assertSee('Đang xử lý thanh toán.');
    $this->assertDatabaseMissing('enrollment_grants', ['payment_id' => $payment->id]);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);

    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
    $ipn = route('payments.vnpay.ipn', $payload);
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    $this->post(route('login.store'), ['email' => $student->email, 'password' => 'ValidPass123!'])
        ->assertSessionHasNoErrors();
    $this->get(route('orders.index'))->assertSee([$order->order_number, '350.000 ₫', 'Thanh toán thành công.', $status]);
    $this->get($status)->assertSee('Thanh toán thành công.')->assertDontSee('Thanh toán bằng VNPAY');
    $this->get($detail)->assertSee('Bạn đã có quyền học khóa học này.')->assertDontSee(route('orders.store', $course));
    $this->assertDatabaseHas('enrollment_grants', [
        'enrollment_id' => $student->enrollments()->sole()->id, 'payment_id' => $payment->id,
        'granted_revision_id' => $course->published_revision_id,
    ]);
    $this->assertDatabaseHas('revenue_allocations', [
        'payment_id' => $payment->id, 'policy_id' => $policy->id, 'instructor_amount' => 245000, 'platform_amount' => 105000,
    ]);

    Livewire::actingAs($admin)->test(ListOrders::class)
        ->set('activeTab', 'paid')->searchTable($order->order_number)->assertCanSeeTableRecords([$order])
        ->assertTableColumnStateSet('payment_status', PaymentDisplayStatus::Succeeded, $order->refresh());
    $adminDetail = OrderResource::getUrl('view', ['record' => $order]);
    Livewire::test(VnpayPayments::class)->searchTable($payload['vnp_TransactionNo'])
        ->assertCanSeeTableRecords([$payment])->assertSee($adminDetail);
    $this->get($adminDetail)->assertSee($student->name)->assertSee($payload['vnp_TransactionNo'])->assertSee('VNPAY IPN');
    $this->get(route('filament.admin.resources.students.view', $student))->assertSee($course->title);
});

test('a rejected notification leaves checkout resumable only by its owner until a valid IPN arrives', function (array $fields, string $code, array $changes = []): void {
    publishCheckoutPolicy(User::factory()->admin()->create());
    $student = User::factory()->create();
    $payment = startCourseCheckout($student, checkoutCourse());
    $order = $payment->order;
    $checkout = route('orders.payment.vnpay', $order->order_number);

    $this->actingAs(User::factory()->create())->get(route('orders.index'))->assertDontSee($order->order_number);
    $this->get(route('orders.payment.show', $order->order_number))->assertNotFound();
    $this->post($checkout)->assertNotFound();
    $payload = [...vnpayIpn($payment, $fields), ...$changes];
    $this->getJson(route('payments.vnpay.ipn', $payload))->assertJsonPath('RspCode', $code);
    $this->assertDatabaseMissing('enrollments', ['user_id' => $student->id]);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);

    $this->actingAs($student)->post($checkout)->assertRedirect($payment->pay_url);
    expect($order->payments()->sole()->status)->toBe('processing');
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $this->get(route('orders.index'))->assertSee('Thanh toán thành công.');
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'settled_payment_id' => $payment->id]);
})->with([
    'tampered after signing' => [[], '97', ['vnp_BankCode' => 'CHANGED']],
    'wrong amount' => [['vnp_Amount' => '350000'], '04'],
    'wrong merchant' => [['vnp_TmnCode' => 'OTHER001'], '97'],
    'wrong reference' => [['vnp_TxnRef' => 'UNKNOWN'], '01'],
]);

test('a repeated checkout keeps one order and a new form only cancels an unpaid order', function (): void {
    $student = User::factory()->create();
    $course = checkoutCourse();
    $detail = route('catalog.courses.show', $course);
    $store = route('orders.store', $course);
    $key = $this->actingAs($student)->get($detail)->viewData('checkoutKey');
    $this->post($store, ['checkout_key' => $key])->assertSessionHasNoErrors();
    $original = $student->orders()->sole();
    $this->post($store, ['checkout_key' => $key])->assertRedirectToRoute('orders.payment.show', $original->order_number);
    $this->get(route('orders.index'))->assertSee('Chờ thanh toán');

    $payment = startCourseCheckout($student, $course);
    expect($student->orders()->count())->toBe(2);
    $this->get(route('orders.index'))->assertSeeTextInOrder([
        $payment->order->order_number, 'Đang xử lý thanh toán.', $original->order_number, 'Đã hủy',
    ]);
    $this->post(route('orders.payment.vnpay', $original->order_number))->assertSessionHasErrors('payment');
    $this->assertDatabaseMissing('payments', ['order_id' => $original->id]);
    Livewire::actingAs(User::factory()->admin()->create())->test(ListOrders::class)
        ->set('activeTab', 'cancelled')->assertCanSeeTableRecords([$original])->assertCanNotSeeTableRecords([$payment->order])
        ->set('activeTab', 'pending')->assertCanSeeTableRecords([$payment->order])->assertCanNotSeeTableRecords([$original]);
});

test('an inconclusive IPN blocks a second charge until the original transaction is verified', function (): void {
    $admin = User::factory()->admin()->create();
    publishCheckoutPolicy($admin);
    $student = User::factory()->create();
    $course = checkoutCourse();
    $payment = startCourseCheckout($student, $course);
    $unknown = vnpayIpn($payment, ['vnp_ResponseCode' => '99', 'vnp_TransactionStatus' => '99']);
    $this->getJson(route('payments.vnpay.ipn', $unknown))->assertJsonPath('RspCode', '00');
    $this->get(route('orders.index'))->assertSee('Đang xử lý thanh toán.')->assertDontSee('Thanh toán thất bại.');
    $key = $this->get(route('catalog.courses.show', $course))->viewData('checkoutKey');
    $this->post(route('orders.store', $course), ['checkout_key' => $key])->assertSessionHasNoErrors();
    $other = $student->orders()->whereKeyNot($payment->order_id)->sole();
    $this->get(route('orders.payment.show', $other->order_number))->assertSee('hãy chờ xác minh');
    $this->post(route('orders.payment.vnpay', $other->order_number))->assertSessionHasErrors('payment');
    $this->assertDatabaseMissing('payments', ['order_id' => $other->id]);
    Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Processing, $payment->refresh());

    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $this->assertDatabaseHas('orders', ['id' => $payment->order_id, 'settled_payment_id' => $payment->id]);
    $this->actingAs($student)->get(route('catalog.courses.show', $course))->assertSee('Bạn đã có quyền học khóa học này.');
    $this->post(route('orders.payment.vnpay', $other->order_number))->assertSessionHasErrors('payment');
});

test('a failed attempt stays in admin history after the student retries successfully', function (): void {
    $admin = User::factory()->admin()->create();
    publishCheckoutPolicy($admin);
    $student = User::factory()->create();
    $first = startCourseCheckout($student, checkoutCourse());
    $order = $first->order;
    $failure = vnpayIpn($first, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']);

    $this->getJson(route('payments.vnpay.ipn', $failure))->assertJsonPath('RspCode', '00');
    $this->get(route('orders.index'))->assertSee('Thanh toán thất bại.');
    $this->get(route('orders.payment.show', $order->order_number))->assertSee('Bạn đã hủy giao dịch tại VNPAY')->assertSee('Thử lại với VNPAY');
    $this->travel(1)->minute();
    $this->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $retry = $order->payments()->whereKeyNot($first->id)->sole();
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($retry)))->assertJsonPath('RspCode', '00');

    $this->get(route('orders.index'))->assertSee('Thanh toán thành công.')->assertDontSee('Thanh toán thất bại.');
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $first->id]);
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'settled_payment_id' => $retry->id]);
    $this->actingAs($admin)->get(OrderResource::getUrl('view', ['record' => $order]))
        ->assertSeeInOrder([$retry->provider_order_id, 'Thành công', $first->provider_order_id, 'Thất bại']);
});

test('an admin settles a late charge and the expired purchase becomes accessible exactly once', function (): void {
    $admin = User::factory()->admin()->create();
    publishCheckoutPolicy($admin);
    $student = User::factory()->create();
    $course = checkoutCourse();
    $payment = startCourseCheckout($student, $course);
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->travel(61)->minutes();

    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    $this->get(route('orders.payment.show', $payment->order->order_number))
        ->assertSee('Đã hết hạn')->assertSee('Đơn hàng đang được đối soát.');
    $this->assertDatabaseMissing('enrollments', ['user_id' => $student->id]);

    Livewire::actingAs($admin)->test(VnpayPayments::class)->filterTable('needs_reconciliation')
        ->assertCanSeeTableRecords([$payment])
        ->callAction(TestAction::make('settle_late_payment')->table($payment))
        ->assertNotified('Đã cấp quyền học và phân bổ doanh thu.')->assertCanNotSeeTableRecords([$payment]);
    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    $this->actingAs($student)->get(route('orders.index'))->assertSee('Thanh toán thành công.');
    $this->get(route('catalog.courses.show', $course))->assertSee('Bạn đã có quyền học khóa học này.');
    expect($student->enrollments()->sole()->course_id)->toBe($course->id);
    expect($payment->allocation()->sole()->instructor_amount)->toBe('245000.00');
});
