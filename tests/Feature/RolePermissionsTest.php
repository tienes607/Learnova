<?php

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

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

test('an admin with payout access can inspect an instructor balance independently of user management', function (): void {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    $this->actingAs($admin);
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'users.manage')->delete();

    $this->get(InstructorBalanceResource::getUrl('view', ['record' => $instructor]))->assertOk();

    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'payouts.manage')->delete();

    $this->get(InstructorBalanceResource::getUrl('view', ['record' => $instructor]))->assertForbidden();
});
