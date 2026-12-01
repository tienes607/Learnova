<?php

use App\Filament\Instructor\Widgets\InstructorRevenueSummaryWidget;
use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Models\User;
use App\Notifications\PayoutConfirmationCode;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 11, 30));
    ParallelTesting::resolveTokenUsing(fn (): string => 'payout-'.getmypid());
    Storage::fake('local');
});

/** @return array{request_key: string, amount: string, channel_account: string, bank_name: string, account_number: string, account_holder: string} */
function instructorPayoutData(string $amount = '2'): array
{
    return [
        'request_key' => (string) Str::uuid(),
        'amount' => $amount,
        'channel_account' => 'SOURCE-01',
        'bank_name' => 'Ngân hàng kiểm thử',
        'account_number' => '00123456789',
        'account_holder' => 'Giảng viên kiểm thử',
    ];
}

function instructorPayoutReceipt(): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        'receipt.png',
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV4sAAAAASUVORK5CYII=', true),
    );
}

test('an admin reserves eligible VND from the instructor balance and duplicate submissions return the same payout', function (): void {
    $fixture = modelFixture('RevenueAllocation')['models'];
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $this->actingAs($admin);
    $data = instructorPayoutData('3');

    $this->get(InstructorBalanceResource::getUrl(panel: 'admin'))->assertOk()->assertSee('4 ₫');

    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->callAction('create_payout', data: $data)
        ->assertHasNoActionErrors()
        ->assertNotified('Đã tạo lệnh chi trả.');

    $payout = $instructor->payouts()->sole();

    $this->get(PayoutResource::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSeeText('Lịch sử chi trả giảng viên')
        ->assertSeeText('Chọn giảng viên để chi trả')
        ->assertSeeHtml('<div class="fi-ta-cell-label">Mã chi trả</div>')
        ->assertSeeText($payout->payout_number);

    expect($payout->status)->toBe('requested')
        ->and($payout->amount)->toBe('3.00')
        ->and($payout->method)->toBe('manual_bank_transfer')
        ->and($payout->destination_snapshot['account_number'])->toBe('00123456789')
        ->and(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('1');

    $this->assertDatabaseHas('payout_items', [
        'payout_id' => $payout->id,
        'allocation_id' => $fixture['RevenueAllocation']->id,
        'amount' => '3.00',
    ]);
    $this->assertDatabaseHas('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.created']);

    $service = app(ManageInstructorPayouts::class);
    expect($service->create($admin, $instructor, $data)->id)->toBe($payout->id);
    expect(fn () => $service->create($admin, $instructor, [...$data, 'amount' => '1']))
        ->toThrow(DomainException::class, 'Lệnh này đã được tạo');
    expect(fn () => $service->create($admin, $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'vượt số dư');
    expect($instructor->payouts()->count())->toBe(1);
});

test('payout eligibility excludes held and sandbox funds in the wrong environment and applies effective adjustments', function (): void {
    $fixture = modelFixture('FinancialAdjustment')['models'];
    $instructor = $fixture['Instructor'];
    $allocation = $fixture['RevenueAllocation'];
    $adjustment = $fixture['FinancialAdjustment'];

    $adjustment->forceFill(['kind' => 'manual', 'instructor_delta' => '-1.00', 'basis_delta' => '-1.00'])->save();
    $summary = app(InstructorRevenueSummary::class);

    expect($summary->calculate($instructor)['available'])->toBe('3');

    $allocation->forceFill(['eligible_at' => now()->addDay()])->save();
    expect($summary->calculate($instructor)['available'])->toBe('0');

    $allocation->forceFill(['eligible_at' => now()->subDay()])->save();
    $fixture['Payment']->forceFill(['reconciliation_status' => 'required'])->save();
    expect($summary->calculate($instructor)['available'])->toBe('0');

    $fixture['Payment']->forceFill(['reconciliation_status' => 'none', 'environment' => 'production'])->save();
    expect($summary->calculate($instructor)['available'])->toBe('0');
});

test('the instructor dashboard hides an unreliable balance and restores it after the allocation is corrected', function (): void {
    $fixture = modelFixture('RevenueAllocation')['models'];
    $orderInstructor = $fixture['Instructor'];
    $allocationInstructor = User::factory()->instructor()->create();
    $fixture['RevenueAllocation']->forceFill(['instructor_id' => $allocationInstructor->id])->saveOrFail();

    Livewire::actingAs($orderInstructor)->withoutLazyLoading()
        ->test(InstructorRevenueSummaryWidget::class)
        ->assertSee('Dữ liệu số dư cần được kiểm tra.')
        ->assertDontSee('Tiền được hưởng');

    $fixture['RevenueAllocation']->forceFill(['instructor_id' => $orderInstructor->id])->saveOrFail();

    Livewire::test(InstructorRevenueSummaryWidget::class)
        ->assertSee('4 ₫')
        ->assertDontSee('Dữ liệu số dư cần được kiểm tra.');
});

test('an instructor blocked after loading the page cannot reserve a payout', function (): void {
    $fixture = modelFixture('RevenueAllocation')['models'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);

    User::query()->whereKey($instructor->id)->update(['payouts_blocked' => true]);

    expect(fn () => $service->create($fixture['Admin'], $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'đang bị hạn chế');
    expect($instructor->payouts()->exists())->toBeFalse();
});

test('a mislinked allocation hides the balance and blocks new payouts for both instructors', function (): void {
    $fixture = modelFixture('RevenueAllocation')['models'];
    $instructor = $fixture['Instructor'];
    $otherInstructor = User::factory()->instructor()->create();
    $fixture['RevenueAllocation']->forceFill(['instructor_id' => $otherInstructor->id])->save();
    $admin = $fixture['Admin'];
    $this->actingAs($admin);

    $this->get(InstructorBalanceResource::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('Cần kiểm tra dữ liệu số dư');

    $summary = app(InstructorRevenueSummary::class);
    $service = app(ManageInstructorPayouts::class);

    foreach ([$instructor, $otherInstructor] as $affectedInstructor) {
        expect($summary->calculate($affectedInstructor)['available'])->toBeNull();
        expect(fn () => $service->create($admin, $affectedInstructor, instructorPayoutData()))
            ->toThrow(DomainException::class, 'Dữ liệu số dư cần được kiểm tra');
    }

    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])->assertActionHidden('create_payout');
});

test('the creator confirms a transfer with an emailed code and receipt and the ledger records it once', function (): void {
    Notification::fake();
    $fixture = modelFixture('RevenueAllocation')['models'];
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $this->actingAs($admin);
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData());

    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])
        ->callAction('send_confirmation_code')
        ->assertNotified('Đã gửi mã xác nhận qua email.');

    $notice = Notification::sent($admin, PayoutConfirmationCode::class)->sole();

    $page->mountAction('confirm_payout')
        ->set('mountedActions.0.data.external_reference', 'BANK-TRANSFER-01')
        ->set('mountedActions.0.data.code', $notice->code === '999999' ? '999998' : '999999')
        ->set('mountedActions.0.data.evidence', instructorPayoutReceipt())
        ->callMountedAction()
        ->assertNotified('Mã xác nhận sai hoặc đã hết hạn.');

    expect($payout->refresh()->status)->toBe('requested');

    $page->set('mountedActions.0.data.code', $notice->code)
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Đã xác nhận chi trả thành công.')
        ->assertActionHidden('confirm_payout');

    $payout->refresh();
    expect($payout->status)->toBe('succeeded')
        ->and($payout->confirmed_by)->toBe($admin->id)
        ->and($payout->external_reference)->toBe('BANK-TRANSFER-01')
        ->and($payout->paid_at)->not->toBeNull()
        ->and(hash('sha256', Storage::disk('local')->get($payout->evidence_key)))->toBe($payout->evidence_hash);

    $page->callAction('download_evidence')->assertFileDownloaded();
    $this->assertDatabaseHas('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.confirmed']);

    $balance = app(InstructorRevenueSummary::class)->calculate($instructor);
    expect($balance['paid'])->toBe('2')
        ->and($balance['pending_payout'])->toBe('0')
        ->and($balance['available'])->toBe('2');

    expect(fn () => $service->cancel($admin, $payout, 'Ngân hàng báo lỗi'))
        ->toThrow(DomainException::class, 'đã được xử lý');
});

test('cancelling a failed bank transfer makes the reserved amount available again', function (): void {
    $fixture = modelFixture('RevenueAllocation')['models'];
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $this->actingAs($admin);
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData('4'));

    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->assertSee('0 ₫')
        ->assertSee('Đang chờ số dư khả dụng')
        ->assertActionHidden('create_payout');

    Livewire::test(ViewPayout::class, ['record' => $payout->id])
        ->callAction('cancel_payout', data: ['reason' => 'Ngân hàng từ chối giao dịch.'])
        ->assertHasNoActionErrors()
        ->assertNotified('Đã hủy lệnh và giải phóng số dư đang giữ.');

    expect($payout->refresh()->status)->toBe('cancelled')
        ->and($payout->failure_reason)->toBe('Ngân hàng từ chối giao dịch.')
        ->and(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('4');

    $replacement = $service->create($admin, $instructor, instructorPayoutData('4'));
    $this->assertDatabaseHas('payout_items', [
        'payout_id' => $replacement->id,
        'allocation_id' => $fixture['RevenueAllocation']->id,
        'amount' => '4.00',
    ]);
});

test('the same bank reference cannot complete two payouts for the same source account', function (): void {
    Notification::fake();
    $fixture = modelFixture('RevenueAllocation')['models'];
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $first = $service->create($admin, $instructor, instructorPayoutData());
    $second = $service->create($admin, $instructor, instructorPayoutData());

    $service->sendConfirmationCode($admin, $first);
    $firstCode = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $service->confirm($admin, $first, 'SAME-BANK-REFERENCE', instructorPayoutReceipt(), $firstCode);

    $service->sendConfirmationCode($admin, $second);
    $secondCode = Notification::sent($admin, PayoutConfirmationCode::class)->last()->code;
    expect(fn () => $service->confirm($admin, $second, 'SAME-BANK-REFERENCE', instructorPayoutReceipt(), $secondCode))
        ->toThrow(DomainException::class, 'Mã giao dịch đã được ghi nhận');

    expect($second->refresh()->status)->toBe('requested')
        ->and(Storage::disk('local')->allFiles('payout-evidence/'.$second->id))->toBe([]);
    Storage::disk('local')->assertExists($first->refresh()->evidence_key);
    $this->assertDatabaseMissing('audit_logs', ['payout_id' => $second->id, 'action' => 'payout.confirmed']);
});

test('only an active admin can manage payouts and only the creator can request a confirmation code', function (): void {
    $fixture = modelFixture('RevenueAllocation')['models'];
    $service = app(ManageInstructorPayouts::class);
    $instructor = $fixture['Instructor'];
    $admin = $fixture['Admin'];
    $payout = $service->create($admin, $instructor, instructorPayoutData());

    $this->actingAs($instructor)
        ->get(PayoutResource::getUrl('view', ['record' => $payout], panel: 'admin'))
        ->assertForbidden();

    $otherAdmin = User::factory()->admin()->create();
    $this->actingAs($otherAdmin);
    Livewire::test(ViewPayout::class, ['record' => $payout->id])
        ->assertActionHidden('send_confirmation_code')
        ->assertActionHidden('confirm_payout');

    expect(fn () => $service->sendConfirmationCode($otherAdmin, $payout))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->create($instructor, $instructor, instructorPayoutData()))->toThrow(AuthorizationException::class);
});
