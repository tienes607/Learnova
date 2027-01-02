<?php

use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\PaymentDisplayStatus;
use App\Filament\Support\RevenueReportMetrics;
use App\Filament\Widgets\RevenueAllocationsHistoryTableWidget;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Models\User;
use App\Notifications\DecisionNotification;
use App\Services\AdminSystemStatsMetrics;
use App\Services\AllocatePaymentRevenue;
use App\Services\InstructorRevenueSummary;
use App\Services\PublishRevenuePolicy;
use App\Services\SettlePurchase;
use App\Services\VnpayCheckout;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../Support/VnpayPurchase.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['services.vnpay.tmn_code' => 'TESTLN01', 'services.vnpay.hash_secret' => 'test-secret-key']);
    $this->travelTo('2050-03-01 01:00:00');
});

test('a verified sale stores the fee and rounds the split once per payment', function (string $rule, string $rate, int $fee, int $deduction, int $share, int $platform, string $net): void {
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
        'fee_rule' => $rule, 'gateway_fee_pct' => $rate,
    ]);
    $payment = vnpayAttempt(vnpayOrder());
    $url = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->getJson($url)->assertJsonPath('RspCode', '00');
    $this->getJson($url)->assertJsonPath('RspCode', '02');
    $allocation = $payment->allocation()->sole();
    expect($allocation->basis_amount)->toBe('499005.00')
        ->and((int) $allocation->gateway_fee_amount)->toBe($fee)
        ->and((int) $allocation->fee_before_split)->toBe($deduction)
        ->and((int) $allocation->instructor_amount)->toBe($share)
        ->and((int) $allocation->platform_amount)->toBe($platform)
        ->and(app(InstructorRevenueSummary::class)->calculate($allocation->instructor)['available'])->toBe((string) $share);

    Livewire::actingAs($admin)->withoutLazyLoading()->test(RevenueAllocationsHistoryTableWidget::class)
        ->assertSee(RevenuePolicy::FEE_RULES[$rule])
        ->assertTableColumnStateSet('platform_net', $net, $allocation);
})->with([
    [RevenuePolicy::PLATFORM_FEE, '2', 9980, 0, 349304, 149701, '139721.00'],
    [RevenuePolicy::SHARED_FEE, '2', 9980, 9980, 342318, 146707, '146707.00'],
    [RevenuePolicy::SHARED_FEE, '0.0001', 0, 0, 349304, 149701, '149701.00'],
]);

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

test('only an admin can settle a verified late purchase once using the purchased revision and original policy', function (): void {
    Notification::fake();
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $request = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->travel(61)->minutes();
    $this->getJson($request)->assertJsonPath('RspCode', '00');
    $this->actingAs($order->buyer)->get(route('orders.payment.show', $order->order_number))
        ->assertSee('Đã hết hạn')->assertSee('Đơn hàng đang được đối soát.');
    $purchases = app(SettlePurchase::class);
    expect(fn () => $purchases->settleLatePayment($order->buyer, $payment))->toThrow(AuthorizationException::class);

    $admin = User::factory()->admin()->create();
    $settle = TestAction::make('settle_late_payment')->table($payment);
    $page = Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Processing, $payment->refresh())
        ->callAction($settle)->assertNotified('Chưa có chính sách hiệu lực tại thời điểm thanh toán.');
    expect($order->fresh()->status)->toBe('expired')->and($payment->grant()->exists())->toBeFalse();
    $this->assertDatabaseMissing('enrollments', ['user_id' => $order->user_id, 'course_id' => $order->course_id]);

    $policy = app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 01:00:00', 'effective_to' => '2050-03-01 01:02:00',
        'instructor_share_pct' => 70, 'waiting_period_days' => 7,
    ]);
    $this->travel(1)->day();
    $page->callAction($settle)->assertNotified('Đã cấp quyền học và phân bổ doanh thu.')
        ->assertActionHidden($settle)->assertActionHidden(TestAction::make('record_external_refund')->table($payment))
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Succeeded, $payment->refresh());

    $this->getJson($request)->assertJsonPath('RspCode', '02');
    expect(fn () => $purchases->settleLatePayment($admin, $payment))->toThrow(DomainException::class)
        ->and(fn () => $purchases->recordExternalRefund($admin, $payment, 'RF-123'))->toThrow(DomainException::class)
        ->and($order->fresh()->settled_payment_id)->toBe($payment->id)
        ->and($order->fresh()->paid_at->equalTo($payment->succeeded_at))->toBeTrue()
        ->and($payment->auditLogs()->where('action', 'payment.settled')->sole()->actor_id)->toBe($admin->id)
        ->and($payment->auditLogs()->where('action', 'enrollment.paid_granted')->sole()->actor_id)->toBe($admin->id)
        ->and($payment->grant()->sole()->granted_at->equalTo(now()))->toBeTrue()
        ->and($payment->grant()->sole()->granted_revision_id)->toBe($order->purchased_revision_id)
        ->and($payment->allocation()->sole()->policy_id)->toBe($policy->id);
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id, 'reconciliation_status' => 'resolved', 'reconciled_by' => $admin->id, 'reconciliation_outcome' => 'settled',
    ]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'revenue.allocated', 'actor_id' => $admin->id, 'payment_id' => $payment->id]);
    Notification::assertSentToTimes($order->buyer, DecisionNotification::class, 1);
    $this->actingAs($order->buyer)->get(route('orders.payment.show', $order->order_number))->assertSee('Thanh toán thành công.');
});

test('an external refund requires a reference and releases checkout without granting access or recording revenue', function (): void {
    config(['services.vnpay.callback_base_url' => 'https://learnova.example.test']);
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $request = route('payments.vnpay.ipn', vnpayIpn($payment));
    vnpayAttempt($order, [
        'status' => 'failed', 'verification_source' => 'ipn', 'verified_at' => now()->addMinutes(2),
        'created_at' => now()->addMinute(),
    ]);
    $this->travel(61)->minutes();
    $this->getJson($request)->assertJsonPath('RspCode', '00');
    $this->actingAs($order->buyer)->get(route('orders.index'))->assertSee('Đơn hàng đang được đối soát.');
    $newOrder = vnpayOrder($order->course, $order->buyer);
    $checkout = app(VnpayCheckout::class);
    $purchases = app(SettlePurchase::class);
    $admin = User::factory()->admin()->create();
    expect($checkout->canStart($newOrder))->toBeFalse()
        ->and(fn () => $purchases->recordExternalRefund($order->buyer, $payment, 'RF-123'))->toThrow(AuthorizationException::class)
        ->and(fn () => $purchases->recordExternalRefund($admin, $payment, '   '))->toThrow(DomainException::class)
        ->and(fn () => $purchases->recordExternalRefund($admin, $payment, str_repeat('X', 201)))->toThrow(DomainException::class);

    $refund = TestAction::make('record_external_refund')->table($payment);
    Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->callAction($refund, ['reference' => ''])->assertHasActionErrors(['reference' => 'required'])
        ->setActionData(['reference' => ' RF-123 '])->callMountedAction()->assertHasNoActionErrors()
        ->assertNotified('Đã ghi nhận hoàn tiền bên ngoài.')->assertActionHidden($refund)
        ->assertActionHidden(TestAction::make('settle_late_payment')->table($payment))
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Refunded, $payment->refresh());
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertSee('RF-123');
    Livewire::test(ListOrders::class)->filterTable('payment_status', 'refunded')
        ->assertCanSeeTableRecords([$order])->assertCanNotSeeTableRecords([$newOrder]);
    $report = app(RevenueReportMetrics::class);
    $from = now()->startOfDay();
    $until = now()->endOfDay();
    expect($report->summary($from, $until))->toMatchArray([
        'payment_total' => 0.0, 'adjusted_total' => 0.0, 'external_refund_total' => 499005.0,
    ]);
    expect($report->trend($from, $until, 'day')['refunds'])->toBe([499005.0])
        ->and($report->summary($from->copy()->subDay(), $from)['external_refund_total'])->toBe(0.0)
        ->and(app(AdminSystemStatsMetrics::class)->getMetrics())->toMatchArray(['external_refund_count' => 1, 'external_refund_total' => '499005.00']);
    $this->get(RevenueReportDetails::getUrl(['type' => 'refunds', 'from' => $from->toDateString(),
        'until' => $until->format('Y-m-d H:i:s.u')], panel: 'admin'))->assertOk()->assertSee('RF-123')->assertSee($order->order_number);
    $this->getJson($request)->assertJsonPath('RspCode', '02');
    expect(fn () => $purchases->settleLatePayment($admin, $payment))->toThrow(DomainException::class)
        ->and(fn () => $purchases->recordExternalRefund($admin, $payment, 'RF-456'))->toThrow(DomainException::class)
        ->and($order->fresh()->status)->toBe('expired')->and($payment->grant()->exists())->toBeFalse()
        ->and($payment->allocation()->exists())->toBeFalse()->and($checkout->canStart($newOrder))->toBeTrue();
    $this->assertDatabaseHas('payments', [
        'id' => $payment->id, 'status' => 'succeeded', 'reconciliation_status' => 'resolved', 'reconciled_by' => $admin->id,
        'reconciliation_outcome' => 'reversal_resolved_external', 'reconciliation_reference' => 'RF-123',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'payment.refunded_external', 'payment_id' => $payment->id, 'actor_id' => $admin->id, 'evidence_key' => 'RF-123',
    ]);
    $this->actingAs($order->buyer)->get(route('orders.payment.show', $order->order_number))
        ->assertSee('Giao dịch đã được hoàn tiền bên ngoài hệ thống.');
    $this->get(route('orders.index'))->assertSee('Giao dịch đã được hoàn tiền bên ngoài hệ thống.');
});

test('a duplicate late charge can only be recorded as refunded and requires matching IPN evidence', function (): void {
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $paidOrder = vnpayOrder($order->course, $order->buyer);
    $paid = vnpayAttempt($paidOrder);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($paid)))->assertJsonPath('RspCode', '00');
    $this->travel(61)->minutes();
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $admin = User::factory()->admin()->create();
    $purchases = app(SettlePurchase::class);
    Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->assertActionHidden(TestAction::make('settle_late_payment')->table($payment))
        ->assertActionVisible(TestAction::make('record_external_refund')->table($payment));
    expect(fn () => $purchases->settleLatePayment($admin, $payment))->toThrow(DomainException::class, 'đã có quyền học')
        ->and(fn () => $purchases->recordExternalRefund($admin, $paid, 'RF-123'))->toThrow(DomainException::class);
    $ipn = $payment->notifications()->sole();
    $fields = $ipn->payload;
    $ipn->forceFill(['payload' => [...$fields, 'vnp_Amount' => '500000']])->saveOrFail();
    expect(fn () => $purchases->recordExternalRefund($admin, $payment, 'RF-123'))->toThrow(DomainException::class, 'IPN')
        ->and(fn () => $purchases->settleLatePayment($admin, $payment))->toThrow(DomainException::class, 'IPN');
    $ipn->forceFill(['payload' => $fields])->saveOrFail();
    $purchases->recordExternalRefund($admin, $payment, 'RF-123');
    expect($payment->grant()->exists())->toBeFalse()->and($payment->allocation()->exists())->toBeFalse()
        ->and($paid->grant()->exists())->toBeTrue()->and($paidOrder->fresh()->status)->toBe('paid');
});

test('an admin can record a refund for an unsettled charge on a closed order', function (string $status, string $outcome): void {
    $admin = User::factory()->admin()->create(['name' => 'Admin Đối Soát VNPAY']);
    $order = vnpayOrder();
    $payment = vnpayAttempt($order);
    $settled = null;

    if ($status === 'paid') {
        app(PublishRevenuePolicy::class)->publish($admin, [
            'effective_from' => '2050-03-01 01:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 7,
        ]);
        $settled = vnpayAttempt($order);
        $this->getJson(route('payments.vnpay.ipn', vnpayIpn($settled)))->assertJsonPath('RspCode', '00');
    } else {
        $order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->saveOrFail();
    }

    $request = route('payments.vnpay.ipn', vnpayIpn($payment));
    $this->getJson($request)->assertJsonPath('RspCode', '00');
    $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reconciliation_status' => 'required']);

    $purchases = app(SettlePurchase::class);
    expect(fn () => $purchases->settleLatePayment($admin, $payment))->toThrow(DomainException::class)
        ->and(fn () => $purchases->recordExternalRefund($order->buyer, $payment, 'RF-EXTRA'))->toThrow(AuthorizationException::class);

    $this->travel(5)->minutes();
    $refund = TestAction::make('record_external_refund')->table($payment);
    $page = Livewire::actingAs($admin)->test(VnpayPayments::class)
        ->assertActionVisible($refund)
        ->assertActionHidden(TestAction::make('settle_late_payment')->table($payment))
        ->assertActionHidden(TestAction::make('allocate_revenue')->table($payment));

    if ($settled !== null) {
        $page->assertActionHidden(TestAction::make('record_external_refund')->table($settled));
        expect(fn () => $purchases->recordExternalRefund($admin, $settled, 'RF-SETTLED'))->toThrow(DomainException::class);
    }

    $page->callAction($refund, ['reference' => ' RF-EXTRA '])->assertHasNoActionErrors()
        ->assertNotified('Đã ghi nhận hoàn tiền bên ngoài.')->assertActionHidden($refund)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Refunded, $payment->refresh());
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->assertSee('RF-EXTRA')->assertSee('Admin Đối Soát VNPAY')->assertSee('Đã hoàn tiền bên ngoài');

    $this->getJson($request)->assertJsonPath('RspCode', '02');
    expect(fn () => $purchases->recordExternalRefund($admin, $payment, 'RF-AGAIN'))->toThrow(DomainException::class)
        ->and($order->fresh()->status)->toBe($status)
        ->and($order->fresh()->settled_payment_id)->toBe($settled?->id)
        ->and($payment->grant()->exists())->toBeFalse()
        ->and($payment->allocation()->exists())->toBeFalse()
        ->and($payment->auditLogs()->where('action', 'payment.refunded_external')->count())->toBe(1);

    if ($settled !== null) {
        expect($settled->grant()->exists())->toBeTrue()->and($settled->allocation()->exists())->toBeTrue();
    }

    $this->assertDatabaseHas('payments', [
        'id' => $payment->id, 'status' => 'succeeded', 'reconciliation_status' => 'resolved', 'reconciled_by' => $admin->id,
        'reconciled_at' => '2050-03-01 01:05:00', 'reconciliation_outcome' => $outcome, 'reconciliation_reference' => 'RF-EXTRA',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'payment.refunded_external', 'payment_id' => $payment->id, 'actor_id' => $admin->id, 'evidence_key' => 'RF-EXTRA',
    ]);
    expect(app(RevenueReportMetrics::class)->summary(now()->startOfDay(), now()->endOfDay()))->toMatchArray([
        'payment_total' => $settled === null ? 0.0 : 499005.0, 'external_refund_total' => 499005.0,
    ]);
})->with([
    'duplicate on a paid order' => ['paid', Payment::DUPLICATE_EXTERNAL_REFUND],
    'charge on a cancelled order' => ['cancelled', Payment::EXTERNAL_REFUND],
]);
