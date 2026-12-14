<?php

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

uses(DatabaseTransactions::class);

function purchaseHistoryCourse(): Course
{
    $course = Course::factory()->create(['price' => 499000, 'sale_price' => 379000]);
    $revision = CourseRevision::factory()->for($course)->create(['title' => 'Laravel <cơ bản>']);
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();

    return $course;
}

test('students see their own order snapshots newest first with links to the corresponding VNPAY pages', function (): void {
    $this->freezeSecond();
    $student = User::factory()->create();
    $course = purchaseHistoryCourse();
    $orders = Order::factory()->forCourse($course, $student);
    $older = $orders->create(['created_at' => now()->subHours(2)]);
    $newer = $orders->create();
    $other = Order::factory()->forCourse($course, User::factory()->create())->create();
    $course->forceFill(['title' => 'Tên khóa học mới', 'price' => 650000, 'sale_price' => null])->save();

    $this->actingAs($student)->get(route('orders.index', ['user_id' => $other->user_id]))
        ->assertOk()
        ->assertSee('data-theme="learnova"', false)
        ->assertSee('<h1 id="purchase-history-title"', false)
        ->assertSeeInOrder([
            $newer->order_number, 'Chờ thanh toán', route('orders.payment.show', $newer->order_number),
            $older->order_number, $older->created_at->format('d/m/Y H:i'), 'Đã hết hạn', route('orders.payment.show', $older->order_number),
        ])
        ->assertSee('Laravel <cơ bản>')->assertSee('379.000 ₫')->assertSeeText('Xem chi tiết')
        ->assertDontSee('Tên khóa học mới')->assertDontSee('650.000 ₫')->assertDontSee($other->order_number);

    $this->get(route('orders.payment.show', $older->order_number))->assertSee('Đã hết hạn')->assertSee($older->order_number);
});

test('history distinguishes the latest transaction result from the order status', function (): void {
    $this->freezeSecond();
    $student = User::factory()->create();
    $orders = Order::factory()->forCourse(purchaseHistoryCourse(), $student);
    $failed = $orders->create();
    Payment::factory()->forOrder($failed)->failed()->create(['verification_source' => 'ipn', 'verified_at' => now()]);
    $retry = $orders->create();
    Payment::factory()->forOrder($retry)->failed()->create(['verification_source' => 'ipn', 'verified_at' => now()]);
    Payment::factory()->forOrder($retry)->create(['status' => 'unknown']);
    $paid = $orders->create();
    $payment = Payment::factory()->forOrder($paid)->create([
        'status' => 'succeeded', 'verification_source' => 'ipn', 'verified_at' => now(),
        'provider_transaction_id' => 'history-paid-'.$paid->id, 'succeeded_at' => now(),
    ]);
    $paid->forceFill(['status' => 'paid', 'settled_payment_id' => $payment->id, 'paid_at' => now()])->save();
    $cancelled = $orders->create(['status' => 'cancelled', 'cancelled_at' => now()]);

    $this->actingAs($student)->get(route('orders.index'))->assertSeeTextInOrder([
        $cancelled->order_number, 'Đã hủy', 'Chưa thanh toán.',
        $paid->order_number, 'Đã thanh toán', 'Thanh toán thành công.',
        $retry->order_number, 'Đang xử lý thanh toán.',
        $failed->order_number, 'Thanh toán thất bại.',
    ]);
});

test('students can reach older purchases on the following page', function (): void {
    $this->freezeSecond();
    $student = User::factory()->create();
    $orders = Order::factory()->forCourse(purchaseHistoryCourse(), $student)->count(16)->create();

    $this->actingAs($student)->get(route('orders.index'))->assertSee('Trang sau')
        ->assertSee($orders->last()->order_number)->assertDontSee($orders->first()->order_number);
    $this->get(route('orders.index', ['page' => 2]))->assertSee('Trang trước')
        ->assertSee($orders->first()->order_number)->assertDontSee($orders->last()->order_number);
    $this->get(route('orders.index', ['page' => 3]))
        ->assertSeeTextInOrder(['Trang này không có đơn hàng.', 'Về trang đầu']);
});

test('a student without purchases sees the empty history', function (): void {
    $this->actingAs(User::factory()->create())->get(route('orders.index'))
        ->assertOk()->assertSeeTextInOrder(['Bạn chưa có đơn hàng nào.', 'Khám phá khóa học']);
});

test('guests must sign in to view purchase history', function (): void {
    $this->get(route('orders.index'))->assertUnauthorized();
});

test('a locked learner loses the authenticated session before purchase history is returned', function (): void {
    $student = User::factory()->locked()->create();
    $order = Order::factory()->forCourse(purchaseHistoryCourse(), $student)->create();

    $this->actingAs($student)->getJson(route('orders.index'))
        ->assertForbidden()->assertJsonPath('message', 'Tài khoản của bạn đã bị khóa.')
        ->assertDontSee($order->order_number);

    $this->assertGuest();
});

test('other roles cannot open student purchase history', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]))->get(route('orders.index'))->assertForbidden();
})->with(['admin', 'instructor']);

test('a history query failure is reported and shown separately from an empty history', function (): void {
    $student = User::factory()->create();
    Exceptions::fake();
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_contains($query, 'from `orders`')) {
            throw new QueryException('mysql', $query, [], new RuntimeException('History unavailable'));
        }
    });

    $this->actingAs($student)->get(route('orders.index'))->assertServiceUnavailable()
        ->assertSee('Chưa thể tải lịch sử mua hàng.')->assertDontSee('Bạn chưa có đơn hàng nào.');
    Exceptions::assertReported(QueryException::class);
});
