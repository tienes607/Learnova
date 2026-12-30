<?php

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('role grants restrict sensitive actions and locked accounts receive no permissions', function (string $role, string $allowed, string $denied): void {
    $user = User::factory()->create(['role' => $role]);

    expect($user->hasPermission($allowed))->toBeTrue()
        ->and($user->hasPermission($denied))->toBeFalse();

    $user->forceFill(['status' => 'locked'])->save();
    expect($user->hasPermission($allowed))->toBeFalse();
})->with([
    ['student', 'orders.pay-own', 'users.manage'],
    ['instructor', 'courses.teach', 'payouts.manage'],
    ['admin', 'users.change-role', 'orders.pay-own'],
]);

test('revoking role assignment prevents an admin from changing roles or creating privileged accounts', function (): void {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'users.change-role')->delete();
    $service = app(UserAccountGovernance::class);

    expect(fn () => $service->changeRole($admin, $student, 'instructor'))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->createAccount($admin, ['role' => 'admin'], 'student'))->toThrow(AuthorizationException::class);
    expect($student->fresh()->role)->toBe('student');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'user.role_changed', 'subject_user_id' => $student->id]);
});

test('revoking the purchase history grant takes effect on the next HTTP request', function (): void {
    $student = User::factory()->create();
    $this->actingAs($student)->get(route('home'))->assertOk()->assertSee('href="'.route('orders.index').'"', false);
    $this->get(route('orders.index'))->assertOk();

    DB::table('role_permissions')->where('role', 'student')->where('permission', 'orders.view-own')->delete();

    $this->get(route('home'))->assertOk()->assertDontSee('href="'.route('orders.index').'"', false);
    $this->get(route('orders.index'))->assertForbidden();
});

test('consecutive role changes audit the current stored role even when the caller has an older user instance', function (): void {
    $actor = User::factory()->admin()->create();
    $student = User::factory()->create();
    $service = app(UserAccountGovernance::class);
    $service->changeRole($actor, $student, 'instructor');

    $service->changeRole($actor, $student, 'student');

    $lastEvent = $student->subjectAuditLogs()->where('action', 'user.role_changed')->latest('id')->firstOrFail();
    expect($lastEvent->before_data)->toBe(['role' => 'instructor'])
        ->and($lastEvent->after_data)->toBe(['role' => 'student']);
});

test('unresolved financial obligations block role changes in the current environment', function (string $fixture, string $model, array $changes): void {
    $this->travelTo(now()->setDate(2026, 12, 3));
    $models = modelFixture($fixture)['models'];
    $instructor = $models['Instructor'];
    $models[$model]->forceFill($changes)->saveOrFail();
    $admin = User::factory()->admin()->create();

    expect(fn () => app(UserAccountGovernance::class)->changeRole($admin, $instructor, 'student'))
        ->toThrow(InvalidArgumentException::class, 'nghĩa vụ tài chính');
    expect($instructor->refresh()->role)->toBe('instructor');
})->with([
    'negative balance' => ['FinancialAdjustment', 'FinancialAdjustment', ['kind' => 'manual', 'instructor_delta' => -5, 'basis_delta' => -5]],
    'open payout' => ['Payout', 'Payout', ['status' => 'requested']],
    'payment pending' => ['Payment', 'Payment', ['status' => 'pending']],
    'payment unknown' => ['Payment', 'Payment', ['status' => 'unknown']],
    'payment needs reconciliation' => ['Payment', 'Payment', ['status' => 'failed', 'reconciliation_status' => 'required']],
]);

test('a zero balance still blocks role changes during a dispute but another environment does not', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 3));
    $models = modelFixture('FinancialAdjustment')['models'];
    $models['FinancialAdjustment']->forceFill(['kind' => 'manual', 'instructor_delta' => -4, 'basis_delta' => -4])->saveOrFail();
    $models['RevenueAllocation']->forceFill(['disputed_at' => now()])->saveOrFail();
    $service = app(UserAccountGovernance::class);
    expect(fn () => $service->changeRole($models['Admin'], $models['Instructor'], 'student'))
        ->toThrow(InvalidArgumentException::class, 'Khoản thu #'.$models['RevenueAllocation']->id.' đang tranh chấp.');

    $models['Course']->forceFill(['status' => 'unpublished'])->saveOrFail();
    $models['Payment']->forceFill(['environment' => 'production', 'reconciliation_status' => 'required'])->saveOrFail();
    $service->changeRole($models['Admin'], $models['Instructor'], 'student');
    expect($models['Instructor']->refresh()->role)->toBe('student');
});

test('role change errors only identify the open payout when the admin can inspect it', function (): void {
    $models = modelFixture('Payout')['models'];
    $change = fn () => app(UserAccountGovernance::class)->changeRole($models['Admin'], $models['Instructor'], 'student');
    expect($change)->toThrow(InvalidArgumentException::class, 'Lệnh chi trả '.$models['Payout']->payout_number.' chưa hoàn tất.');
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'payouts.manage')->delete();
    expect($change)->toThrow(InvalidArgumentException::class, 'Có lệnh chi trả chưa hoàn tất.');
});

test('an instructor without debt must unpublish paid courses before leaving the role', function (): void {
    $models = modelFixture('Order')['models'];
    $admin = User::factory()->admin()->create();
    $service = app(UserAccountGovernance::class);
    $instructor = $models['Instructor'];
    expect(fn () => $service->changeRole($admin, $instructor, 'student'))->toThrow(InvalidArgumentException::class, 'gỡ xuất bản');
    $models['Course']->forceFill(['status' => 'unpublished'])->saveOrFail();
    $service->changeRole($admin, $instructor, 'student');
    expect($instructor->fresh()->role)->toBe('student');
});

test('an order without a payment attempt does not prevent a role change', function (): void {
    $this->travelTo(now()->setDate(2026, 11, 18)->setTime(0, 10));
    $student = modelFixture('Order')['models']['User'];
    app(UserAccountGovernance::class)->changeRole(User::factory()->admin()->create(), $student, 'instructor');
    expect($student->refresh()->role)->toBe('instructor');
});

test('an admin with payout access can inspect an instructor balance independently of user management', function (): void {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    $this->actingAs($admin);
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'users.manage')->delete();

    $this->get(InstructorBalanceResource::getUrl('view', ['record' => $instructor]))->assertOk();
    $accounts = app(UserAccountGovernance::class);
    $accounts->setPayoutRestriction($admin, $instructor, true, 'Đang kiểm tra');

    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'payouts.manage')->delete();

    $this->get(InstructorBalanceResource::getUrl('view', ['record' => $instructor]))->assertForbidden();
    expect(fn () => $accounts->setPayoutRestriction($admin, $instructor, false, 'Mở lại'))->toThrow(AuthorizationException::class);
    expect($instructor->refresh()->payouts_blocked)->toBeTrue();
});
