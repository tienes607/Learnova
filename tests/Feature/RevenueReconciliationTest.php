<?php

use App\Filament\Pages\VnpayPayments;
use App\Models\User;
use App\Services\AllocatePaymentRevenue;
use App\Services\InstructorRevenueSummary;
use App\Services\PublishRevenuePolicy;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../Support/VnpayPurchase.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['services.vnpay.tmn_code' => 'TESTLN01', 'services.vnpay.hash_secret' => 'test-secret-key']);
    $this->travelTo('2050-03-01 01:00:00');
});

test('an admin can allocate a settled payment once after filling a policy gap', function (bool $legacy): void {
    $admin = User::factory()->admin()->create();
    $policies = app(PublishRevenuePolicy::class);
    $policies->publish($admin, [
        'effective_from' => '2050-03-01 01:02:00', 'instructor_share_pct' => 60, 'waiting_period_days' => 3,
    ]);
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $ipn = route('payments.vnpay.ipn', vnpayIpn($payment, ['vnp_PayDate' => '20500301080100']));
    $this->travelTo('2050-03-01 01:03:00.123456');
    $this->getJson($ipn)->assertJsonPath('RspCode', '00');
    if ($legacy) {
        $payment->refresh()->forceFill(['provider_paid_at' => null])->saveOrFail();
    }
    $action = TestAction::make('allocate_revenue')->table($payment);
    $page = Livewire::actingAs($admin)->test(VnpayPayments::class);
    $page->callAction($action)->assertNotified('Chưa có chính sách hiệu lực tại thời điểm thanh toán.');
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reconciliation_status' => 'required']);

    $this->travel(2)->days();
    $policy = $policies->publish($admin, [
        'effective_from' => '2050-03-01 01:00:00', 'effective_to' => '2050-03-01 01:02:00',
        'instructor_share_pct' => 70, 'waiting_period_days' => 7,
    ]);
    $page->callAction($action)->assertNotified('Đã phân bổ doanh thu.')->assertActionHidden($action);

    $this->getJson($ipn)->assertJsonPath('RspCode', '02');
    expect(fn () => app(AllocatePaymentRevenue::class)->reconcile($admin, $payment))
        ->toThrow(DomainException::class, 'không đủ điều kiện');
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id, 'provider_paid_at' => '2050-03-01 01:01:00', 'reconciliation_status' => 'resolved',
        'reconciled_by' => $admin->id, 'reconciliation_outcome' => 'settled',
    ]);
    $allocation = $payment->allocation()->sole();
    $this->assertDatabaseHas('revenue_allocations', [
        'id' => $allocation->id, 'policy_id' => $policy->id, 'instructor_id' => $order->instructor_id,
        'basis_amount' => '499005.00', 'instructor_amount' => '349304.00', 'platform_amount' => '149701.00',
        'recognized_at' => '2050-03-01 01:03:00.123456', 'eligible_at' => '2050-03-08 01:03:00.123456',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'revenue.allocated', 'payment_id' => $payment->id, 'actor_id' => $admin->id, 'allocation_id' => $allocation->id,
    ]);
    $summary = app(InstructorRevenueSummary::class);
    expect($summary->calculate($order->instructor))->toMatchArray(['earned' => '349304', 'available' => '0']);
    $this->travelTo('2050-03-08 01:03:00.123456');
    expect($summary->calculate($order->instructor)['available'])->toBe('349304');
})->with(['stored transaction date' => false, 'original verified notification' => true]);

test('reconciliation refuses unauthorized users and a changed payment date in an archived IPN', function (): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 01:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 7,
    ]);
    $service = app(AllocatePaymentRevenue::class);
    expect(fn () => $service->reconcile($order->buyer, $payment))->toThrow(AuthorizationException::class);
    $payment->refresh()->forceFill(['provider_paid_at' => null])->saveOrFail();
    $notification = $payment->notifications()->sole();
    $notification->forceFill(['payload' => [...$notification->payload, 'vnp_PayDate' => '20500301080100']])->saveOrFail();

    expect(fn () => $service->reconcile($admin, $payment))->toThrow(DomainException::class, 'VNPAY');
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reconciliation_status' => 'required']);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
});

test('a late charge on an expired order cannot be reconciled as a missing allocation', function (): void {
    $payment = vnpayAttempt(vnpayOrder());
    $request = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->travel(61)->minutes();
    $this->getJson($request)->assertJsonPath('RspCode', '00');
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 01:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 7,
    ]);

    Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->assertActionHidden(TestAction::make('allocate_revenue')->table($payment));
    expect(fn () => app(AllocatePaymentRevenue::class)->reconcile($admin, $payment))
        ->toThrow(DomainException::class, 'không đủ điều kiện');
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reconciliation_status' => 'required']);
    $this->assertDatabaseMissing('revenue_allocations', ['payment_id' => $payment->id]);
});
