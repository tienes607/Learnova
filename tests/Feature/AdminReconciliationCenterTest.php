<?php

use App\Filament\Pages\ReconciliationCenter;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\DecisionNotification;
use App\Services\ReviewOverduePayment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';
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
    Http::preventStrayRequests();
});

test('only the assigned reviewer can release a stale checkout with evidence and a late IPN reopens it', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $order = vnpayOrder();
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $order->order_number))->assertStatus(303);
    $payment = $order->payments()->sole();
    $claim = TestAction::make('claim_review')->table($payment);
    $confirm = TestAction::make('confirm_uncharged')->table($payment);
    Livewire::actingAs($admin)->test(ReconciliationCenter::class)->assertActionHidden($claim);
    $this->travel(25)->hours();
    Livewire::test(ReconciliationCenter::class)->assertSeeText('Quá 24 giờ')
        ->callAction($claim)->assertNotified('Đã tiếp nhận giao dịch.');
    expect($payment->refresh()->assigned_admin_id)->toBe($admin->id);
    $review = app(ReviewOverduePayment::class);
    expect(fn () => $review->confirmUncharged($other, $payment, 'DOC-01', 'Không thu tiền'))->toThrow(DomainException::class);
    Livewire::test(ReconciliationCenter::class)
        ->callAction($confirm, ['reference' => '', 'reason' => ''])->assertHasActionErrors(['reference', 'reason'])
        ->unmountAction()
        ->callAction($confirm, ['reference' => 'DOC-01', 'reason' => 'VNPAY xác nhận không thu tiền'])
        ->assertNotified('Đã xác nhận chưa thu tiền.');
    expect($payment->refresh()->reconciliation_outcome)->toBe('confirmed_failed');
    $this->assertDatabaseHas('audit_logs', ['action' => 'payment.confirmed_failed', 'payment_id' => $payment->id, 'evidence_key' => 'DOC-01']);
    Notification::assertSentToTimes($order->buyer, DecisionNotification::class, 1);
    $next = vnpayOrder($order->course, $order->buyer);
    $this->actingAs($order->buyer)->post(route('orders.payment.vnpay', $next->order_number))->assertStatus(303);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    expect($payment->refresh()->reconciliation_status)->toBe('required')
        ->and($payment->status)->toBe('succeeded')->and($payment->grant()->exists())->toBeFalse();
    expect(fn () => $review->confirmUncharged($admin, $payment, 'DOC-02', 'Kết quả cũ'))->toThrow(DomainException::class);
    $this->assertDatabaseHas('audit_logs', ['payment_id' => $payment->id, 'action' => 'payment.late_success']);
});

test('the center separates pending, duplicate and unallocated payments in the current environment', function (): void {
    $admin = User::factory()->admin()->create();
    $order = vnpayOrder();
    $winner = vnpayAttempt($order);
    $duplicate = vnpayAttempt($order);
    $waiting = vnpayOrder();
    $this->actingAs($waiting->buyer)->post(route('orders.payment.vnpay', $waiting->order_number))->assertStatus(303);
    $pending = $waiting->payments()->sole();
    $production = vnpayAttempt(vnpayOrder(), ['environment' => 'production']);
    foreach ([$winner, $duplicate] as $payment) {
        $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    }

    $this->actingAs($admin)->get(ReconciliationCenter::getUrl())->assertOk()->assertSeeText('Trung tâm đối soát');
    Livewire::test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$production, $winner, $duplicate])
        ->assertActionVisible(TestAction::make('check_vnpay')->table($pending));
    Livewire::withQueryParams(['group' => 'duplicate'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$duplicate])->assertCanNotSeeTableRecords([$winner, $pending])
        ->assertActionHidden(TestAction::make('settle_late_payment')->table($duplicate))
        ->assertActionVisible(TestAction::make('record_external_refund')->table($duplicate));
    Livewire::withQueryParams(['group' => 'unallocated'])->test(ReconciliationCenter::class)
        ->searchTable($order->order_number)->assertCanSeeTableRecords([$winner])->assertCanNotSeeTableRecords([$duplicate])
        ->assertActionVisible(TestAction::make('allocate_revenue')->table($winner));
    Livewire::withQueryParams(['group' => 'late'])->test(ReconciliationCenter::class)
        ->assertCanNotSeeTableRecords([$duplicate, $winner]);
});

test('late payment evidence and refund decisions move to history without exposing the signed payload', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $payment = vnpayAttempt(vnpayOrder());
    $this->travel(61)->minutes();
    $ipn = vnpayIpn($payment);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '00');
    $this->actingAs($admin);
    $evidence = TestAction::make('evidence')->table($payment);
    $refund = TestAction::make('record_external_refund')->table($payment);

    Livewire::withQueryParams(['group' => 'late'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$payment])
        ->assertActionVisible(TestAction::make('settle_late_payment')->table($payment))
        ->mountAction($evidence)->assertMountedActionModalSee(['VNPAY IPN', 'Chữ ký hợp lệ', 'Chưa cấp'])
        ->assertMountedActionModalDontSee([$ipn['vnp_SecureHash'], 'vnp_BankTranNo'])
        ->unmountAction()
        ->callAction($refund, ['reference' => ''])->assertHasActionErrors(['reference' => 'required'])
        ->unmountAction()
        ->callAction($refund, ['reference' => 'RETURN-2050'])->assertNotified('Đã ghi nhận hoàn tiền bên ngoài.')
        ->assertCanNotSeeTableRecords([$payment]);

    expect($payment->refresh()->reconciliation_outcome)->toBe(Payment::EXTERNAL_REFUND);
    Notification::assertSentTo($payment->order->buyer, DecisionNotification::class,
        fn (DecisionNotification $notice): bool => $notice->title === '[Thử nghiệm] Đã ghi nhận hoàn tiền');
    Livewire::withQueryParams(['group' => 'resolved'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$payment])->assertActionHidden($refund)
        ->mountAction($evidence)->assertMountedActionModalSee(['RETURN-2050', $admin->name, 'Ghi nhận hoàn tiền bên ngoài']);
    Http::assertNothingSent();
});

test('payout reviewers see only their queues, reasons and links to the existing confirmation workflow', function (): void {
    $payout = modelFixture('Payout')['root'];
    $requested = modelFixture('Payout')['root'];
    $payout->forceFill(['status' => 'unknown', 'approved_at' => now(), 'failure_reason' => 'Cần kiểm tra sao kê'])->saveOrFail();
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'orders.manage')->delete();
    $this->actingAs($payout->creator);

    Livewire::test(ReconciliationCenter::class)
        ->assertSet('group', 'payout')->assertDontSeeText('Thanh toán trùng')
        ->assertCanSeeTableRecords([$payout])->assertCanNotSeeTableRecords([$requested])
        ->assertActionHasUrl(TestAction::make('view_payout')->table($payout), PayoutResource::getUrl('view', ['record' => $payout]))
        ->mountAction(TestAction::make('evidence')->table($payout))->assertMountedActionModalSee('Cần kiểm tra sao kê');
    $this->get(ReconciliationCenter::getUrl(['group' => 'late']))->assertForbidden();
    $this->get(ReconciliationCenter::getUrl(['group' => 'invalid']))->assertNotFound();

    $this->actingAs(User::factory()->create())->get(ReconciliationCenter::getUrl())->assertForbidden();
});

test('reviewing orders alone cannot authorize a refund or reveal payout history', function (): void {
    $admin = User::factory()->admin()->create();
    $payment = vnpayAttempt(vnpayOrder());
    $this->travel(61)->minutes();
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $this->actingAs($admin);
    $page = Livewire::withQueryParams(['group' => 'late'])->test(ReconciliationCenter::class);
    $refund = TestAction::make('record_external_refund')->table($payment);
    $page->mountAction($refund);

    DB::table('role_permissions')->where('role', 'admin')
        ->whereIn('permission', ['payouts.manage', 'revenue-policies.manage'])->delete();
    $page->setActionData(['reference' => 'UNAUTHORIZED'])->callMountedAction();
    expect($payment->refresh()->reconciliation_status)->toBe('required');
    Livewire::withQueryParams(['group' => 'late'])->test(ReconciliationCenter::class)
        ->assertCanSeeTableRecords([$payment])->assertDontSeeText('Chi trả cần kiểm tra')->assertActionHidden($refund);
    $this->get(ReconciliationCenter::getUrl(['group' => 'payout_history']))->assertForbidden();
});
