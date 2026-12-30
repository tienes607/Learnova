<?php

use App\Filament\Widgets\FinancialAdjustmentsHistoryTableWidget;
use App\Filament\Widgets\RevenueAllocationsHistoryTableWidget;
use App\Models\User;
use App\Services\AdjustRevenue;
use App\Services\InstructorRevenueSummary;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    Storage::fake('local');
});

test('adjustments affect the balance immediately and a single reversal restores it with separate proof', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $admin = User::factory()->admin()->create();
    $allocation = $models['RevenueAllocation'];
    $summary = app(InstructorRevenueSummary::class);
    $service = app(AdjustRevenue::class);
    $data = ['request_key' => (string) Str::uuid(), 'instructor_delta' => '-2', 'platform_delta' => 1,
        'reason' => 'Hiệu chỉnh', 'evidence' => UploadedFile::fake()->image('proof.png')];
    $entry = $service->record($admin, $allocation, 'manual', $data);
    expect($entry->basis_delta)->toBe('-1.00')
        ->and($summary->calculate($models['Instructor'])['available'])->toBe('2')
        ->and($entry->auditLogs()->sole()->actor_id)->toBe($admin->id)
        ->and(fn () => $service->record($admin, $allocation, 'manual', $data))->toThrow(DomainException::class, 'đã được ghi nhận');
    Storage::disk('local')->assertExists($entry->evidence_key);

    $reverse = fn () => $service->record($admin, $entry, 'reversal', [
        ...$data, 'request_key' => (string) Str::uuid(), 'instructor_delta' => 99,
    ]);
    $reversal = $reverse();
    expect($reversal->instructor_delta)->toBe('2.00')
        ->and($reversal->platform_delta)->toBe('-1.00')
        ->and($reversal->basis_delta)->toBe('1.00')
        ->and($summary->calculate($models['Instructor'])['available'])->toBe('4')
        ->and($reverse)->toThrow(DomainException::class, 'đã được đảo')
        ->and(Storage::disk('local')->allFiles('adjustment-evidence'))->toHaveCount(2);
});

test('manual adjustments keep the last dong of both shares in the ledger and history', function (): void {
    $allocation = modelFixture('RevenueAllocation')['root'];
    $admin = User::factory()->admin()->create();
    Livewire::actingAs($admin)->withoutLazyLoading()->test(RevenueAllocationsHistoryTableWidget::class)
        ->mountAction(TestAction::make('manual')->table($allocation))
        ->set('mountedActions.0.data.instructor_delta', '9007199254740993')
        ->set('mountedActions.0.data.platform_delta', '-9007199254740993')
        ->set('mountedActions.0.data.reason', 'Phân bổ lại')
        ->set('mountedActions.0.data.evidence', UploadedFile::fake()->image('allocation.png'))
        ->callMountedAction()->assertHasNoActionErrors();
    expect($allocation->adjustments()->sole()->basis_delta)->toBe('0.00');
    Livewire::test(FinancialAdjustmentsHistoryTableWidget::class)
        ->assertSee('+9.007.199.254.740.993 ₫')->assertSee('-9.007.199.254.740.993 ₫');
});

test('admins can confirm an unknown fee of zero and download the receipt in history', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $allocation = $models['RevenueAllocation'];
    $admin = User::factory()->admin()->create();
    $page = Livewire::actingAs($admin)->withoutLazyLoading()->test(RevenueAllocationsHistoryTableWidget::class);
    $page->mountAction(TestAction::make('gateway_fee_confirmation')->table($allocation))
        ->set('mountedActions.0.data.gateway_fee_delta', '0')
        ->set('mountedActions.0.data.reason', 'Miễn phí cổng')
        ->set('mountedActions.0.data.evidence', UploadedFile::fake()->image('proof.png'))
        ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Đã ghi nhận điều chỉnh.');
    $entry = $allocation->adjustments()->sole();
    expect($entry->gateway_fee_delta)->toBe('0.00');
    Livewire::test(FinancialAdjustmentsHistoryTableWidget::class)
        ->callAction(TestAction::make('downloadAdjustment')->table($entry))->assertFileDownloaded();
    expect(fn () => app(AdjustRevenue::class)->record($admin, $allocation, 'gateway_fee_confirmation', [
        'gateway_fee_delta' => 1, 'request_key' => (string) Str::uuid(), 'reason' => 'Lặp',
        'evidence' => UploadedFile::fake()->image('repeat.png'),
    ]))->toThrow(DomainException::class, 'đã có phí');

    Livewire::test(FinancialAdjustmentsHistoryTableWidget::class)
        ->assertSee($admin->name)
        ->mountAction(TestAction::make('reversal')->table($entry))
        ->set('mountedActions.0.data.reason', 'Điều chỉnh lại phí cổng')
        ->set('mountedActions.0.data.evidence', UploadedFile::fake()->image('reverse.png'))
        ->callMountedAction()->assertHasNoActionErrors()->assertSee('Đã có bút toán đảo');
    $corrected = app(AdjustRevenue::class)->record($admin, $allocation, 'gateway_fee_confirmation', [
        'gateway_fee_delta' => 1, 'request_key' => (string) Str::uuid(), 'reason' => 'Phí thực tế',
        'evidence' => UploadedFile::fake()->image('corrected.png'),
    ]);
    expect($corrected->gateway_fee_delta)->toBe('1.00');
});

test('invalid proof, wrong environment and unauthorized adjustments never change the ledger', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $admin = User::factory()->admin()->create();
    $service = app(AdjustRevenue::class);
    $allocation = $models['RevenueAllocation'];
    $data = ['request_key' => (string) Str::uuid(), 'instructor_delta' => 1, 'platform_delta' => -1,
        'reason' => 'Kiểm tra', 'evidence' => UploadedFile::fake()->create('file.txt')];
    expect(fn () => $service->record($models['Instructor'], $allocation, 'manual', $data))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->record($admin, $allocation, 'manual', $data))->toThrow(DomainException::class);
    $models['Payment']->forceFill(['environment' => 'production'])->saveOrFail();
    $data['evidence'] = UploadedFile::fake()->image('proof.png');
    expect(fn () => $service->record($admin, $allocation, 'manual', $data))->toThrow(DomainException::class, 'môi trường')
        ->and($allocation->adjustments()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('adjustment-evidence'))->toBeEmpty();
});
