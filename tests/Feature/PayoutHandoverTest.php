<?php

use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Models\User;
use App\Services\ManageInstructorPayouts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('only an open payout without an active handler can be taken over once with a reason', function (): void {
    $models = modelFixture('Payout')['models'];
    $payout = $models['Payout'];
    $admin = User::factory()->admin()->create();
    $service = app(ManageInstructorPayouts::class);
    $claim = fn () => $service->takeOver($admin, $payout, 'Bàn giao');
    expect($claim)->toThrow(AuthorizationException::class);
    $models['Admin']->forceFill(['status' => 'locked'])->saveOrFail();
    expect(fn () => $service->takeOver($models['Instructor'], $payout, 'Bàn giao'))->toThrow(AuthorizationException::class);
    $snapshot = $payout->only(['created_by', 'status', 'amount', 'destination_snapshot']);
    Livewire::actingAs($admin)->test(ViewPayout::class, ['record' => $payout->id])
        ->callAction('takeOver', ['reason' => ' '])->assertHasActionErrors(['reason' => 'required'])
        ->set('mountedActions.0.data.reason', 'Bàn giao')->callMountedAction()->assertNotified('Đã tiếp nhận lệnh chi trả.');
    expect($payout->refresh()->handlerId())->toBe($admin->id)
        ->and($payout->only(array_keys($snapshot)))->toBe($snapshot)
        ->and($payout->auditLogs()->sole()->reason)->toBe('Bàn giao')
        ->and($claim)->toThrow(AuthorizationException::class);
    $models['Admin']->forceFill(['status' => 'active'])->saveOrFail();
    expect($models['Admin']->can('confirm', $payout))->toBeFalse()
        ->and($admin->can('confirm', $payout))->toBeTrue();
    $admin->forceFill(['status' => 'locked'])->saveOrFail();
    $payout->forceFill(['status' => 'cancelled', 'failure_reason' => 'Đã hủy'])->saveOrFail();
    expect(fn () => $service->takeOver($models['Admin'], $payout, 'Đã đóng'))->toThrow(AuthorizationException::class);
});

test('a stale session cannot approve or obtain a code after losing the payout permission', function (): void {
    $models = modelFixture('Payout')['models'];
    $payout = $models['Payout'];
    $creator = $models['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $creator->fresh()->forceFill(['role' => 'student'])->saveOrFail();

    expect(fn () => $service->sendConfirmationCode($creator, $payout))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->startBankTransfer($creator, $payout))->toThrow(AuthorizationException::class);
    $next = User::factory()->admin()->create();
    $service->takeOver($next, $payout, 'Đổi vai trò người phụ trách');
    expect($payout->refresh()->handlerId())->toBe($next->id)
        ->and($payout->created_by)->toBe($creator->id);
});
