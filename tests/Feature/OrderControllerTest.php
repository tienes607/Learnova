<?php

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/** @param array<string, mixed> $attributes */
function orderableCourse(array $attributes = []): Course
{
    $course = Course::factory()->create($attributes);
    $revision = CourseRevision::factory()->for($course)->create(['title' => 'Laravel <cơ bản>']);
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();

    return $course;
}

test('guests return to the selected course after login and still need to confirm the purchase', function (): void {
    $course = orderableCourse();
    $student = User::factory()->create(['password' => 'ValidPass123!']);
    $detailUrl = route('catalog.courses.show', $course);

    $this->get($detailUrl)->assertSee(route('orders.store', $course));
    $this->post(route('orders.store', $course), ['url' => 'https://example.test'])
        ->assertRedirectToRoute('login')
        ->assertSessionHas('checkout.course_id', $course->id)
        ->assertSessionHas('url.intended', $detailUrl);
    $this->post(route('login.store'), ['email' => $student->email, 'password' => 'ValidPass123!'])
        ->assertRedirect($detailUrl);

    $this->get($detailUrl)->assertSee('Xác nhận mua khóa học')
        ->assertSessionMissing('checkout.course_id');
    $this->assertDatabaseMissing(Order::class, ['course_id' => $course->id]);
});

test('the course form creates a pending order at the current price for exactly one hour and continues to VNPAY', function (): void {
    config([
        'services.vnpay.tmn_code' => 'TESTLN01',
        'services.vnpay.hash_secret' => 'test-secret-key',
        'services.vnpay.callback_base_url' => 'https://learnova.example.test',
    ]);
    $this->travelTo(Carbon::parse('2050-03-01 23:45:37.123456'));
    $student = User::factory()->create();
    $course = orderableCourse(['price' => 499000]);
    $page = $this->actingAs($student)->get(route('catalog.courses.show', $course))
        ->assertSee(route('orders.store', $course))
        ->assertDontSee('Chức năng thanh toán đơn hàng đang được hoàn thiện.');
    $key = $page->viewData('checkoutKey');
    $page->assertSee('name="checkout_key" value="'.$key.'"', false)
        ->assertSee('type="submit" form="course-order"', false);
    $course->update(['sale_price' => 379005]);

    $response = $this->post(route('orders.store', $course), [
        'checkout_key' => $key, 'amount' => 1, 'user_id' => $course->instructor_id, 'status' => 'paid',
    ]);

    $order = $student->orders()->sole();
    $response->assertRedirectToRoute('orders.payment.show', $order->order_number);
    $this->assertDatabaseHas(Order::class, [
        'id' => $order->id, 'course_id' => $course->id, 'instructor_id' => $course->instructor_id,
        'checkout_key' => $key, 'course_title' => 'Laravel <cơ bản>', 'purchased_revision_id' => $course->published_revision_id,
        'list_price' => 499000, 'discount_amount' => 119995, 'amount' => 379005, 'currency' => 'VND',
        'status' => 'pending', 'created_at' => '2050-03-01 23:45:37.123456', 'expires_at' => '2050-03-02 00:45:37.123456',
    ]);
    $this->assertDatabaseMissing(Payment::class, ['order_id' => $order->id]);
    $course->update(['sale_price' => null]);
    $this->get($response->headers->get('Location'))->assertSee('Khởi tạo đơn hàng thành công.')
        ->assertSee('Laravel <cơ bản>')->assertSee('07:45:37 02/03/2050 (GMT+7)')
        ->assertSeeInOrder(['499.000 ₫', '119.995 ₫', '379.005 ₫'])
        ->assertSee('Thanh toán bằng VNPAY');
    $this->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    expect($payment->pay_url)->toContain('vnp_Amount=37900500', 'vnp_SecureHash=');
    $this->assertDatabaseMissing('enrollments', ['user_id' => $student->id, 'course_id' => $course->id]);
});

test('replaying a purchase reuses the original snapshot and the key cannot order another course', function (): void {
    $student = User::factory()->create();
    $course = orderableCourse(['price' => 199000]);
    $payload = ['checkout_key' => (string) Str::uuid()];
    $this->actingAs($student)->post(route('orders.store', $course), $payload);
    $order = $student->orders()->sole();
    $course->update(['price' => 299000]);

    $this->post(route('orders.store', $course), $payload)
        ->assertRedirectToRoute('orders.payment.show', $order->order_number);
    $this->post(route('orders.store', orderableCourse()), $payload)->assertSessionHasErrors('order');

    expect($student->orders()->sole()->id)->toBe($order->id);
    $this->assertDatabaseHas(Order::class, ['id' => $order->id, 'status' => 'pending', 'amount' => 199000, 'discount_amount' => 0]);
});

test('only unpaid orders belonging to the same buyer and course are cancelled', function (): void {
    $this->freezeTime();
    $student = User::factory()->create();
    $course = orderableCourse();
    $orders = Order::factory()->forCourse($course, $student);
    $unpaid = $orders->create();
    $failed = $orders->create();
    Payment::factory()->forOrder($failed)->failed()->create(['verified_at' => now(), 'verification_source' => 'ipn']);
    $disputed = $orders->create();
    Payment::factory()->forOrder($disputed)->failed()->create([
        'verified_at' => now(), 'verification_source' => 'ipn', 'reconciliation_status' => 'required',
    ]);
    $otherCourse = Order::factory()->forCourse(orderableCourse(), $student)->create();
    $otherBuyer = Order::factory()->forCourse($course, User::factory()->create())->create();
    $paid = $orders->create();
    $payment = Payment::factory()->forOrder($paid)->create([
        'status' => 'succeeded', 'verified_at' => now(), 'verification_source' => 'ipn',
        'provider_transaction_id' => 'paid-'.$paid->id, 'succeeded_at' => now(),
    ]);
    $paid->forceFill(['status' => 'paid', 'paid_at' => now(), 'settled_payment_id' => $payment->id])->save();

    $this->actingAs($student)->post(route('orders.store', $course), ['checkout_key' => $otherBuyer->checkout_key])
        ->assertSessionHasNoErrors();

    foreach ([$unpaid, $failed] as $cancelled) {
        $this->assertDatabaseHas(Order::class, [
            'id' => $cancelled->id, 'status' => 'cancelled', 'cancelled_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }
    foreach ([$otherCourse, $otherBuyer, $paid, $disputed] as $unchanged) {
        $this->assertDatabaseHas(Order::class, ['id' => $unchanged->id, 'status' => $unchanged->status, 'cancelled_at' => null]);
    }
    $this->assertDatabaseHas(Order::class, [
        'user_id' => $student->id, 'course_id' => $course->id, 'checkout_key' => $otherBuyer->checkout_key, 'status' => 'pending',
    ]);
});

test('an unresolved attempt preserves the old order even when a later attempt has failed', function (string $status): void {
    $student = User::factory()->create();
    $course = orderableCourse();
    $order = Order::factory()->forCourse($course, $student)->create();
    Payment::factory()->forOrder($order)->create(['status' => $status]);
    Payment::factory()->forOrder($order)->failed()->create(['verified_at' => now(), 'verification_source' => 'ipn']);

    $this->actingAs($student)->post(route('orders.store', $course), ['checkout_key' => (string) Str::uuid()])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas(Order::class, ['id' => $order->id, 'status' => 'pending', 'cancelled_at' => null]);
    expect($student->orders()->where('status', 'pending')->count())->toBe(2);
})->with(['processing', 'unknown', 'pending', 'failed']);

test('an invalid purchase key cannot replace an existing order', function (array $payload): void {
    $student = User::factory()->create();
    $course = orderableCourse();
    Order::factory()->forCourse($course, $student)->create();

    $this->actingAs($student)->from(route('catalog.courses.show', $course))
        ->post(route('orders.store', $course), $payload)
        ->assertRedirectToRoute('catalog.courses.show', $course)
        ->assertSessionHasErrors(['checkout_key' => 'Yêu cầu mua không hợp lệ. Vui lòng thử lại.']);

    expect($student->orders()->sole()->status)->toBe('pending');
})->with(['missing' => [[]], 'malformed' => [['checkout_key' => 'malformed']]]);

test('accounts without payment permission cannot place orders', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $course = orderableCourse();
    $detailUrl = route('catalog.courses.show', $course);

    $this->actingAs($user)->get($detailUrl)->assertDontSee('Mua khóa học ngay');
    $this->post(route('orders.store', $course), ['checkout_key' => (string) Str::uuid()])
        ->assertRedirect($detailUrl)->assertSessionHasErrors('order');

    $this->assertDatabaseMissing(Order::class, ['user_id' => $user->id]);
})->with(['admin', 'instructor']);

test('a purchase rechecks account status even if the session still contains an active learner', function (): void {
    $student = User::factory()->create();
    $course = orderableCourse();
    $this->actingAs($student);
    $student->fresh()->forceFill(['status' => 'locked'])->save();

    $this->post(route('orders.store', $course), ['checkout_key' => (string) Str::uuid()])
        ->assertRedirectToRoute('catalog.courses.show', $course)->assertSessionHasErrors('order');

    $this->assertDatabaseMissing(Order::class, ['user_id' => $student->id]);
});

test('unavailable courses and self-purchases cannot create an order', function (string $reason): void {
    $student = User::factory()->create();
    $course = orderableCourse();
    $course->forceFill(match ($reason) {
        'own' => ['instructor_id' => $student->id],
        'free' => ['price' => 0],
        'unsupported price' => ['price' => 4999],
        'unpublished' => ['status' => 'unpublished'],
        'deleted' => ['deleted_at' => now()],
        'blocked' => ['blocked_at' => now(), 'blocked_by' => User::factory()->admin()->create()->id, 'block_reason' => 'Blocked'],
    })->save();

    $this->actingAs($student)->post(route('orders.store', $course), ['checkout_key' => (string) Str::uuid()])
        ->assertRedirectToRoute('catalog.courses.show', $course)
        ->assertSessionHasErrors(['order' => 'Khóa học đã hết hạn hoặc không khả dụng.']);

    $this->get(route('catalog.courses.show', $course))->assertSee('Khóa học đã hết hạn hoặc không khả dụng.');
    $this->assertDatabaseMissing(Order::class, ['course_id' => $course->id]);
})->with(['own', 'free', 'unsupported price', 'unpublished', 'deleted', 'blocked']);

test('an order insert failure rolls back cancellation and shows a safe error on the course', function (): void {
    $student = User::factory()->create();
    $course = orderableCourse();
    $order = Order::factory()->forCourse($course, $student)->create();
    Exceptions::fake();
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_starts_with($query, 'insert into `orders`')) {
            throw new QueryException('mysql', $query, [], new RuntimeException('Insert failed'));
        }
    });

    $this->actingAs($student)->post(route('orders.store', $course), ['checkout_key' => (string) Str::uuid()])
        ->assertRedirectToRoute('catalog.courses.show', $course)
        ->assertSessionHasErrors(['order' => 'Chưa thể tạo đơn hàng. Vui lòng thử lại sau.']);

    Exceptions::assertReported(QueryException::class);
    $this->assertDatabaseHas(Order::class, ['id' => $order->id, 'status' => 'pending', 'cancelled_at' => null]);
});
