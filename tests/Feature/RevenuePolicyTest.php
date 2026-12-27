<?php

use App\Filament\Resources\Revenue\Pages\CreateRevenuePolicy;
use App\Filament\Resources\Revenue\RevenuePolicyResource;
use App\Models\RevenuePolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2050-03-01 01:00:00'));
});

test('the live preview compares both fee rules with the active version without publishing the draft', function (): void {
    $admin = User::factory()->admin()->create();
    $page = Livewire::actingAs($admin)->test(CreateRevenuePolicy::class)
        ->fillForm(['instructor_share_pct' => 70, 'gateway_fee_pct' => 2, 'fee_rule' => RevenuePolicy::SHARED_FEE])
        ->assertSeeText('Chưa có chính sách đang hiệu lực để so sánh.')
        ->assertSeeText(['490.000 ₫', '343.000 ₫', '147.000 ₫', '10.000 ₫']);
    expect(RevenuePolicy::count())->toBe(0);
    $page->fillForm(['waiting_period_days' => 7, 'effective_from' => '2050-03-01 07:00'])
        ->call('create')->assertHasNoFormErrors();
    expect(RevenuePolicy::sole()->fee_rule)->toBe(RevenuePolicy::SHARED_FEE);

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm(['instructor_share_pct' => 70, 'gateway_fee_pct' => 2, 'fee_rule' => RevenuePolicy::PLATFORM_FEE])
        ->assertSeeText(['Hiện tại · v1', '343.000 ₫', '350.000 ₫', '147.000 ₫', '140.000 ₫'])
        ->set('data.sample_amount', '5001')->set('data.instructor_share_pct', '50')
        ->assertSeeText('2.501 ₫')
        ->set('data.instructor_share_pct', '100')->assertSeeText('Khoản thiếu là 100 ₫.')
        ->set('data.sample_amount', '0')->assertSeeText('Nhập số tiền nguyên dương')->assertDontSeeText('Khoản thiếu')
        ->set('data.sample_amount', '5001')->set('data.gateway_fee_pct', 101)->assertSeeText('Nhập tỷ lệ giảng viên và phí cổng');
    expect(RevenuePolicy::sole()->effective_to)->toBeNull();
});

test('an admin can publish and view a revenue policy using Vietnam time', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([
            'instructor_share_pct' => '73.1251',
            'waiting_period_days' => 7,
            'effective_from' => '2050-03-03 09:15',
            'effective_to' => '2050-04-01 10:00',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Đã lưu chính sách doanh thu mới.');

    $policy = RevenuePolicy::query()->latest('version')->firstOrFail();

    expect($policy->auditLogs()->sole()->action)->toBe('policy.published');
    $this->assertDatabaseHas('revenue_policies', [
        'id' => $policy->id,
        'instructor_rate' => '0.731251',
        'waiting_period_days' => 7,
        'effective_from' => '2050-03-03 02:15:00',
        'effective_to' => '2050-04-01 03:00:00',
        'basis_rule' => 'net_paid_before_gateway_fee',
        'fee_bearer' => 'platform',
        'fee_rule' => 'platform_absorbs_gateway_fee',
        'rounding_rule' => 'half_up_instructor_remainder_platform',
        'eligibility_basis' => 'payment_verified_at',
        'approved_by' => $admin->id,
        'approved_at' => '2050-03-01 01:00:00',
    ]);

    $this->get(RevenuePolicyResource::getUrl('view', ['record' => $policy], panel: 'admin'))
        ->assertOk()
        ->assertSee('73,1251%')
        ->assertSee('26,8749%')
        ->assertSee('03/03/2050 09:15:00')
        ->assertSee($admin->name);
});

test('a replacement ends the open policy at its start and keeps both versions in the history', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([
            'instructor_share_pct' => 70,
            'waiting_period_days' => 7,
            'effective_from' => '2050-03-02 09:00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $previousPolicy = RevenuePolicy::query()->latest('version')->firstOrFail();

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([
            'instructor_share_pct' => 80,
            'waiting_period_days' => 0,
            'effective_from' => '2050-03-03 09:00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $replacement = RevenuePolicy::query()->latest('version')->firstOrFail();
    $previousPolicy->refresh();

    expect($replacement->version)->toBe($previousPolicy->version + 1)
        ->and($replacement->effective_to)->toBeNull()
        ->and($previousPolicy->effective_to->equalTo($replacement->effective_from))->toBeTrue()
        ->and($previousPolicy->instructor_rate)->toBe('0.700000')
        ->and(Gate::forUser($admin)->allows('update', $previousPolicy))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $previousPolicy))->toBeFalse();

    $this->travelTo($replacement->effective_from->subSecond());
    $this->get(RevenuePolicyResource::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('Đang hiệu lực')
        ->assertSee('Sắp có hiệu lực');

    $this->travelTo($replacement->effective_from);
    $this->get(RevenuePolicyResource::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('Hết hiệu lực')
        ->assertSee('Đang hiệu lực')
        ->assertDontSee('Sắp có hiệu lực');
});

test('an admin cannot publish during a conflicting fixed period', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $form = [
        'instructor_share_pct' => 70,
        'waiting_period_days' => 7,
        'effective_from' => '2050-03-02 09:00',
        'effective_to' => '2050-03-07 09:00',
    ];

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm($form)
        ->call('create')
        ->assertHasNoFormErrors();

    $policyCount = RevenuePolicy::query()->count();

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([...$form, 'effective_from' => '2050-03-03 09:00'])
        ->call('create')
        ->assertHasFormErrors(['effective_from'])
        ->assertSee('Khoảng hiệu lực bị trùng với một chính sách đã lưu.');

    $this->assertDatabaseCount('revenue_policies', $policyCount);
});

test('a backdated replacement cannot end the previous policy in the past', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $form = [
        'instructor_share_pct' => 70,
        'waiting_period_days' => 7,
        'effective_from' => '2050-02-01 09:00',
    ];

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm($form)
        ->call('create')
        ->assertHasNoFormErrors();

    $previousPolicy = RevenuePolicy::query()->latest('version')->firstOrFail();

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([...$form, 'effective_from' => '2050-02-15 09:00'])
        ->call('create')
        ->assertHasFormErrors(['effective_from']);

    expect($previousPolicy->refresh()->effective_to)->toBeNull()
        ->and(RevenuePolicy::query()->max('version'))->toBe($previousPolicy->version);
});

test('invalid revenue policy terms are rejected by the form', function (string $field, string|int $value, string $rule): void {
    $this->actingAs(User::factory()->admin()->create());
    $policyCount = RevenuePolicy::query()->count();

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([
            'instructor_share_pct' => 70,
            'waiting_period_days' => 7,
            'effective_from' => '2050-03-03 09:00',
            'effective_to' => '2050-03-08 09:00',
            $field => $value,
        ])
        ->call('create')
        ->assertHasFormErrors([$field => $rule]);

    $this->assertDatabaseCount('revenue_policies', $policyCount);
})->with([
    'fraction smaller than database precision' => ['instructor_share_pct', '70.12345', 'regex'],
    'share above 100 percent' => ['instructor_share_pct', 101, 'max'],
    'negative gateway fee' => ['gateway_fee_pct', -1, 'min'],
    'gateway fee too high' => ['gateway_fee_pct', 101, 'max'],
    'fee rate precision' => ['gateway_fee_pct', '2.00001', 'regex'],
    'negative waiting period' => ['waiting_period_days', -1, 'min'],
    'fractional waiting period' => ['waiting_period_days', '2.5', 'integer'],
    'waiting period beyond storage limit' => ['waiting_period_days', '4294967296', 'max'],
    'end before start' => ['effective_to', '2050-03-02 09:00', 'after'],
    'end equal to start' => ['effective_to', '2050-03-03 09:00', 'after'],
]);

test('a fixed revenue policy can be followed immediately by a policy at the opposite share limit', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $form = [
        'instructor_share_pct' => 0, 'waiting_period_days' => 0,
        'effective_from' => '2050-03-03 09:00', 'effective_to' => '2050-03-04 09:00',
    ];
    Livewire::test(CreateRevenuePolicy::class)->fillForm($form)->call('create')->assertHasNoFormErrors();
    $previous = RevenuePolicy::query()->latest('version')->firstOrFail();

    Livewire::test(CreateRevenuePolicy::class)
        ->fillForm([...$form, 'instructor_share_pct' => 100, 'effective_from' => $form['effective_to'], 'effective_to' => null])
        ->call('create')->assertHasNoFormErrors();

    $this->assertDatabaseHas('revenue_policies', [
        'id' => $previous->id, 'instructor_rate' => '0.000000', 'effective_to' => '2050-03-04 02:00:00',
    ]);
    $this->assertDatabaseHas('revenue_policies', [
        'version' => $previous->version + 1, 'instructor_rate' => '1.000000', 'effective_from' => '2050-03-04 02:00:00',
    ]);
});

test('admins can set a fee before splitting a payment', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(CreateRevenuePolicy::class)
        ->fillForm(['instructor_share_pct' => 70, 'waiting_period_days' => 0, 'effective_from' => '2050-03-02 09:00',
            'gateway_fee_pct' => '2.125', 'fee_rule' => RevenuePolicy::SHARED_FEE])
        ->call('create')->assertHasNoFormErrors();
    $policy = RevenuePolicy::query()->latest('version')->firstOrFail();
    expect($policy->gateway_fee_rate)->toBe('0.021250')->and($policy->fee_bearer)->toBe('shared');
    $this->get(RevenuePolicyResource::getUrl('view', ['record' => $policy], panel: 'admin'))
        ->assertSee('Trừ phí trước khi chia')->assertSee('2,125%');
});

test('a student cannot open or invoke the revenue policy form', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(RevenuePolicyResource::getUrl('create', panel: 'admin'))
        ->assertForbidden();

    Livewire::test(CreateRevenuePolicy::class)->assertForbidden();
});
