<?php

use App\Filament\Pages\EnrollmentStats;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Models\User;
use App\Services\ManageLearningAccess;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('an admin revokes and restores the original grant without losing progress', function (): void {
    $models = modelFixture('LessonProgress')['models'];
    $enrollment = $models['Enrollment'];
    $grant = $models['EnrollmentGrant'];
    $admin = User::factory()->admin()->create();
    $page = Livewire::actingAs($admin)->test(EnrollmentStats::class);
    $revoke = TestAction::make('revokeAccess')->table($enrollment);
    $page->callAction($revoke, ['reason' => 'Vi phạm'])->assertHasNoActionErrors();
    expect($grant->fresh()->revocation_reason)->toBe('Vi phạm');
    expect(fn () => app(ManageLearningAccess::class)->setRevoked($admin, $enrollment, true, 'Lặp'))
        ->toThrow(DomainException::class);
    $page->callAction(TestAction::make('restoreAccess')->table($enrollment), ['reason' => 'Đã xác minh']);
    expect($enrollment->grant()->sole()->id)->toBe($grant->id)
        ->and($grant->fresh()->revoked_at)->toBeNull()
        ->and($models['LessonProgress']->fresh())->not->toBeNull()
        ->and($grant->auditLogs()->count())->toBe(2);
});

test('blocking access preserves publication and requires management permission and a reason', function (): void {
    $models = modelFixture('EnrollmentGrant')['models'];
    $course = $models['Course'];
    $admin = User::factory()->admin()->create();
    $access = app(ManageLearningAccess::class);
    expect(fn () => $access->setBlocked($models['User'], $course, true, 'Lý do'))->toThrow(AuthorizationException::class)
        ->and(fn () => $access->setRevoked($models['User'], $models['Enrollment'], true, 'Lý do'))->toThrow(AuthorizationException::class)
        ->and(fn () => $access->setBlocked($admin, $course, true, ' '))->toThrow(DomainException::class);
    $page = Livewire::actingAs($admin)->test(ViewCourse::class, ['record' => $course->id]);
    $page->callAction('blockCourse', ['reason' => 'Bản quyền']);
    expect($course->fresh()->isPubliclyAvailable())->toBeFalse()
        ->and($course->fresh()->status)->toBe('published');
    $page->callAction('unblockCourse', ['reason' => 'Đã giải quyết']);
    expect($course->fresh()->isPubliclyAvailable())->toBeTrue()
        ->and($course->auditLogs()->count())->toBe(2);
});
