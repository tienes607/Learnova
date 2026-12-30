<?php

use App\Models\AuditLog;
use App\Models\DemoWallet;
use App\Models\Order;
use App\Models\User;
use App\Services\ApplyVnpayNotification;
use App\Services\InstructorPayoutAccount;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use App\Services\PublishRevenuePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ModelFixture.php';
require_once __DIR__.'/../Support/VnpayPurchase.php';

/** @return array{int, string, string} */
function runConcurrentRevenueActions(int $adminId, int $instructorId, string $cutover): array
{
    $publish = static function () use ($adminId, $cutover): int {
        throw_unless(DB::connection()->getDatabaseName() === 'learnova_test', RuntimeException::class);

        return Carbon::withTestNow($cutover, static fn (): int => app(PublishRevenuePolicy::class)
            ->publish(User::findOrFail($adminId), [
                'effective_from' => $cutover, 'instructor_share_pct' => 80, 'waiting_period_days' => 3,
            ])->id);
    };
    $reserve = static function () use ($adminId, $instructorId, $cutover): string {
        throw_unless(DB::connection()->getDatabaseName() === 'learnova_test', RuntimeException::class);

        return Carbon::withTestNow($cutover, static function () use ($adminId, $instructorId): string {
            try {
                return app(ManageInstructorPayouts::class)->create(User::findOrFail($adminId), User::findOrFail($instructorId), [
                    'request_key' => (string) Str::uuid(), 'amount' => '4', 'channel_account' => DemoWallet::PLATFORM,
                ])->status;
            } catch (DomainException $exception) {
                return $exception->getMessage();
            }
        });
    };

    return Concurrency::driver('process')->run([$publish, $reserve, $reserve]);
}

/** @return array<string, Model> */
function concurrentRevenueFixture(): array
{
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');

    // Workers use separate MySQL connections, so the fixture must be committed before they start.
    return DB::transaction(function (): array {
        $models = modelFixture('RevenueAllocation')['models'];
        app(InstructorPayoutAccount::class)->activateDemoWallet($models['Instructor']);
        $models['Course']->forceFill(['price' => 100000])->save();
        $models['Buyer'] = User::factory()->create();
        $models['Purchase'] = vnpayOrder($models['Course'], $models['Buyer']);
        $models['Attempt'] = vnpayAttempt($models['Purchase']);

        return $models;
    });
}

beforeEach(function (): void {
    config(['services.vnpay.tmn_code' => 'TESTLN01', 'services.vnpay.hash_secret' => 'test-secret-key']);
    $this->travelTo('2026-11-25 00:00:00');
});

afterEach(function (): void {
    if (! isset($this->models)) {
        return;
    }

    $models = $this->models;
    DB::transaction(function () use ($models): void {
        AuditLog::query()->where('actor_id', $models['Admin']->id)
            ->orWhere('payment_id', $models['Attempt']->id)->delete();
        $models['RevenueAllocation']->payoutItems()->delete();
        $models['Instructor']->payouts()->delete();
        $models['Instructor']->demoWallet()->delete();
        $models['Attempt']->notifications()->delete();
        $models['Attempt']->grant()->delete();
        $models['Buyer']->notifications()->delete();
        $models['Buyer']->enrollments()->delete();
        $models['Instructor']->revenueAllocations()->delete();
        $models['Admin']->approvedRevenuePolicies()->delete();
        foreach (['Order', 'Purchase'] as $key) {
            $order = $models[$key]->refresh();
            $order->forceFill(['status' => 'pending', 'paid_at' => null, 'settled_payment_id' => null])->save();
            $order->payments()->delete();
            $order->delete();
        }
        $models['Course']->forceFill(['status' => 'draft', 'published_revision_id' => null])->save();
        $models['CourseRevision']->delete();
        $models['Course']->forceDelete();
        $models['Category']->delete();
        foreach (['User', 'Buyer', 'Instructor', 'Admin'] as $role) {
            $models[$role]->forceDelete();
        }
    });
});

test('publishing a policy during an IPN preserves the old payout and reserves it only once', function (): void {
    $models = $this->models = concurrentRevenueFixture();
    $adminId = $models['Admin']->id;
    $instructorId = $models['Instructor']->id;
    $cutover = $models['RevenueAllocation']->eligible_at->toDateTimeString();

    $results = [];
    // Commit the replacement after the IPN has read the order but before it selects a policy.
    Order::updated(static function (Order $order) use (&$results, $adminId, $instructorId, $cutover): void {
        if ($order->status === 'paid') {
            $results = runConcurrentRevenueActions($adminId, $instructorId, $cutover);
        }
    });
    $ipn = vnpayIpn($models['Attempt']);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertOk()->assertJsonPath('RspCode', '00');

    expect(array_slice($results, 1))->toEqualCanonicalizing(['requested', 'Số tiền chi trả vượt số dư khả dụng.']);
    $this->assertDatabaseHas('revenue_allocations', [
        'payment_id' => $models['Attempt']->id, 'policy_id' => $results[0],
        'instructor_amount' => '80000.00', 'eligible_at' => '2026-11-28 00:00:00',
    ]);

    $allocation = $models['RevenueAllocation'];
    $this->assertDatabaseHas('revenue_allocations', [
        'id' => $allocation->id, 'policy_id' => $models['RevenuePolicy']->id,
        'instructor_amount' => '4.00', 'eligible_at' => $cutover,
    ]);
    expect($allocation->payoutItems()->sole()->amount)->toBe('4.00');
    expect(app(InstructorRevenueSummary::class)->calculate($models['Instructor']))
        ->toMatchArray(['available' => '0', 'pending_payout' => '4']);
});

/** @param array<string, string> $fields */
function concurrentVnpayDelivery(array $fields): Closure
{
    return static function () use ($fields): string {
        throw_unless(DB::connection()->getDatabaseName() === 'learnova_test', RuntimeException::class);
        config(['services.vnpay.tmn_code' => 'TESTLN01', 'services.vnpay.hash_secret' => 'test-secret-key']);

        return Carbon::withTestNow('2026-11-25 00:00:05', static fn (): string => app(ApplyVnpayNotification::class)
            ->handle($fields, http_build_query($fields))->value);
    };
}

test('simultaneous IPNs for the same purchase grant access and allocate revenue only once', function (): void {
    $models = $this->models = concurrentRevenueFixture();
    $payment = $models['Attempt'];
    $ipn = vnpayIpn($payment);

    $results = Concurrency::driver('process')->run([
        concurrentVnpayDelivery($ipn),
        concurrentVnpayDelivery($ipn),
        concurrentVnpayDelivery(vnpayIpn($payment, ['vnp_OrderInfo' => 'Redelivery'])),
    ]);

    expect($results)->toEqualCanonicalizing(['00', '02', '02']);
    $this->assertDatabaseHas('orders', ['id' => $payment->order_id, 'settled_payment_id' => $payment->id]);
    expect($payment->grant()->count())->toBe(1);
    expect($models['Buyer']->notifications()->sole()->data['title'])->toContain('Thanh toán thành công');
    expect($payment->auditLogs()->where('action', 'payment.settled')->count())->toBe(1)
        ->and($payment->auditLogs()->where('action', 'enrollment.paid_granted')->count())->toBe(1);
    $allocation = $payment->allocation()->sole();
    expect($allocation->policy_id)->toBe($models['RevenuePolicy']->id);
    expect($allocation->instructor_amount)->toBe('70000.00');
    expect($allocation->eligible_at->toDateTimeString())->toBe('2026-12-02 00:00:05');
});
