<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('instructor can save payout account from the unified course and revenue page', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->put(route('instructor.payout-account.update'), [
            'bank_name' => '  ACB  ',
            'account_number' => ' 0009876543 ',
            'account_holder' => '  Nguyen Van A  ',
        ])
        ->assertRedirectToRoute('instructor.courses.index')
        ->assertSessionHas('status', 'Đã lưu tài khoản nhận tiền.');

    $instructor->refresh();

    expect($instructor->payout_account)->toMatchArray([
        'bank_name' => 'ACB',
        'account_number' => '0009876543',
        'account_holder' => 'Nguyen Van A',
    ]);

    $log = $instructor->performedAuditLogs()->where('action', 'payout_account.saved')->sole();
    expect($log->after_data)->toMatchArray([
        'bank_name' => 'ACB',
        'account_last_four' => '6543',
    ]);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('ACB · ••••6543')
        ->assertSee('Nguyen Van A');
});

test('invalid payout account input fails in the payoutAccount error bag without modifying saved account', function (): void {
    $instructor = User::factory()->instructor()->create();
    $instructor->forceFill([
        'payout_account' => [
            'bank_name' => 'Vietcombank',
            'account_number' => '1234567890',
            'account_holder' => 'Giang Vien Cu',
            'registration_id' => '00000000-0000-0000-0000-000000000001',
        ],
    ])->saveOrFail();
    $original = $instructor->payout_account;

    $this->actingAs($instructor)
        ->from(route('instructor.courses.index'))
        ->put(route('instructor.payout-account.update'), [
            'bank_name' => 'ACB',
            'account_number' => '123-abc',
            'account_holder' => 'Nguyen Van A',
        ])
        ->assertRedirectToRoute('instructor.courses.index')
        ->assertSessionHasErrors(['account_number'], errorBag: 'payoutAccount');

    expect($instructor->refresh()->payout_account)->toBe($original);
});

test('instructor can activate demo wallet from the unified page outside production', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->post(route('instructor.demo-wallet.activate'))
        ->assertRedirectToRoute('instructor.courses.index')
        ->assertSessionHas('status', 'Đã kích hoạt ví demo.');

    $wallet = $instructor->demoWallet()->sole();

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Ví demo '.$wallet->code)
        ->assertDontSee('Kích hoạt ví demo');
});

test('payout account and demo wallet actions enforce instructor and receive permissions', function (): void {
    $student = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    $payload = [
        'bank_name' => 'ACB',
        'account_number' => '0009876543',
        'account_holder' => 'Nguyen Van A',
    ];

    $this->actingAs($student)->put(route('instructor.payout-account.update'), $payload)->assertForbidden();
    $this->actingAs($admin)->put(route('instructor.payout-account.update'), $payload)->assertForbidden();
    $this->actingAs($student)->post(route('instructor.demo-wallet.activate'))->assertForbidden();

    DB::table('role_permissions')->where('role', 'instructor')->where('permission', 'payouts.receive')->delete();

    $this->actingAs($instructor)->put(route('instructor.payout-account.update'), $payload)->assertForbidden();
    $this->actingAs($instructor)->post(route('instructor.demo-wallet.activate'))->assertForbidden();
});

test('revenue overview section is hidden on the course page when payouts.view-own permission is revoked', function (): void {
    $instructor = User::factory()->instructor()->create();
    DB::table('role_permissions')->where('role', 'instructor')->where('permission', 'payouts.view-own')->delete();

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertDontSee('Tổng quan thu nhập')
        ->assertDontSee('id="payout-account-modal"', false);
});

test('native instructor payouts page renders all three tabs inside the learnova studio layout', function (string $tab, string $expectedEmptyText): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->get(route('instructor.payouts.index', ['tab' => $tab]))
        ->assertOk()
        ->assertSee('data-theme="learnova"', false)
        ->assertSee('Số dư &amp; chi trả', false)
        ->assertSee('Điều kiện chi trả')
        ->assertSee('Lịch sử chia doanh thu')
        ->assertSee('Lịch sử chi trả')
        ->assertSee('Hoàn tiền &amp; điều chỉnh', false)
        ->assertSee($expectedEmptyText);
})->with([
    'allocations' => ['allocations', 'Chưa có khoản doanh thu được chia.'],
    'payouts' => ['payouts', 'Chưa có lệnh chi trả.'],
    'adjustments' => ['adjustments', 'Chưa có bút toán hoàn tiền hoặc điều chỉnh.'],
]);

test('native instructor payouts page enforces payouts.view-own and instructor role', function (): void {
    $student = User::factory()->create();
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($student)->get(route('instructor.payouts.index'))->assertForbidden();

    DB::table('role_permissions')->where('role', 'instructor')->where('permission', 'payouts.view-own')->delete();

    $this->actingAs($instructor)->get(route('instructor.payouts.index'))->assertForbidden();
});
