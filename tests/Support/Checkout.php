<?php

use App\Filament\Resources\Revenue\Pages\CreateRevenuePolicy;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

require_once __DIR__.'/VnpayPurchase.php';

function configureTestCheckout(): void
{
    test()->withoutVite();
    test()->travelTo('2050-03-01 01:00:00');
    config([
        // Livewire deletes temporary uploads whose real file mtime is older than now()->subDay();
        // with the clock frozen in 2050, every fresh upload would be removed before validation.
        'livewire.temporary_file_upload.cleanup' => false,
        'services.vnpay.tmn_code' => 'TESTLN01',
        'services.vnpay.hash_secret' => 'test-secret-key',
        'services.vnpay.callback_base_url' => 'https://learnova.example.test',
    ]);
}

function publishCheckoutPolicy(User $admin, int $waitingDays = 0): RevenuePolicy
{
    Livewire::actingAs($admin)->test(CreateRevenuePolicy::class)
        ->fillForm([
            'instructor_share_pct' => 70,
            'waiting_period_days' => $waitingDays,
            'effective_from' => '2050-03-01 08:00',
        ])
        ->call('create')->assertHasNoFormErrors()->assertNotified('Đã lưu chính sách doanh thu mới.');

    return RevenuePolicy::query()->where('approved_by', $admin->id)->sole();
}

function checkoutCourse(): Course
{
    $course = Course::factory()->create(['title' => 'Laravel thực hành', 'price' => 450000, 'sale_price' => 350000]);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->saveOrFail();

    return $course;
}

function startCourseCheckout(User $student, Course $course, ?TestResponse $page = null): Payment
{
    $page ??= test()->actingAs($student)->get(route('catalog.courses.show', $course));
    $page->assertSee(route('orders.store', $course));
    $key = $page->viewData('checkoutKey');
    $page->assertSeeHtml('name="checkout_key" value="'.$key.'"');

    $response = test()->post(route('orders.store', $course), ['checkout_key' => $key]);
    $order = $student->orders()->where('checkout_key', $key)->sole();
    $response->assertRedirectToRoute('orders.payment.show', $order->order_number);
    $paymentUrl = route('orders.payment.vnpay', $order->order_number);
    test()->get($response->headers->get('Location'))->assertSee($paymentUrl);
    $redirect = test()->post($paymentUrl)->assertStatus(303);
    $payment = $order->payments()->sole();
    $redirect->assertRedirect($payment->pay_url);

    return $payment;
}
