<?php

use App\Filament\Instructor\Pages\InstructorRevenueOverview;
use App\Filament\Instructor\Widgets\InstructorRevenueSummaryWidget;
use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Filament\Resources\Revenue\Pages\ListInstructorBalances;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\Pages\ViewPayout;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Widgets\PayoutHistoryTableWidget;
use App\Filament\Widgets\RevenueAllocationsHistoryTableWidget;
use App\Models\DemoWallet;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\DecisionNotification;
use App\Notifications\PayoutConfirmationCode;
use App\Services\InstructorPayoutAccount;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use App\Services\ManageRevenueDisputes;
use App\Services\UserAccountGovernance;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['services.payouts.source_accounts.sandbox' => 'SOURCE-01']);
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 11, 30));
    ParallelTesting::resolveTokenUsing(fn (): string => 'payout-'.getmypid());
    Storage::fake('local');
});

/** @return array<string, Model> */
function instructorPayoutFixture(string $root = 'RevenueAllocation'): array
{
    $models = modelFixture($root)['models'];
    $models['Instructor']->forceFill(['payout_account' => [
        'bank_name' => 'Ngân hàng kiểm thử',
        'account_number' => '00123456789',
        'account_holder' => 'Giảng viên kiểm thử',
        'registration_id' => 'f1c39f2a-6e79-47f2-8a0d-617e895fbc69',
    ]])->saveOrFail();

    return $models;
}

/** @return array{request_key: string, amount: string, channel_account: string, registration_id: string} */
function instructorPayoutData(string $amount = '2'): array
{
    return [
        'request_key' => (string) Str::uuid(),
        'amount' => $amount,
        'channel_account' => 'SOURCE-01',
        'registration_id' => 'f1c39f2a-6e79-47f2-8a0d-617e895fbc69',
    ];
}

function instructorPayoutReceipt(): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        'receipt.png',
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV4sAAAAASUVORK5CYII=', true),
    );
}

/** @return array<string, Model> */
function disputedPaidSaleFixture(): array
{
    $fixture = instructorPayoutFixture('FinancialAdjustment');
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $paid = $service->create($admin, $fixture['Instructor'], instructorPayoutData('4'));
    $paid->forceFill([
        'status' => 'succeeded', 'approved_at' => now(), 'confirmed_at' => now(),
        'confirmed_by' => $admin->id, 'paid_at' => now(), 'external_reference' => 'PAID-4',
        'evidence_key' => 'proof/paid', 'evidence_hash' => str_repeat('e', 64),
    ])->saveOrFail();
    app(ManageRevenueDisputes::class)->change($admin, $fixture['RevenueAllocation'], true, 'Cần kiểm tra lại khoản đã chi');
    $fixture['FinancialAdjustment']->forceFill(['kind' => 'manual', 'instructor_delta' => -2, 'basis_delta' => -2])->saveOrFail();

    return $fixture;
}

/** @return array<string, Model> */
function additionalInstructorSale(User $instructor): array
{
    $sale = modelFixture('RevenueAllocation')['models'];
    foreach (['Course', 'Order', 'RevenueAllocation'] as $model) {
        $sale[$model]->forceFill(['instructor_id' => $instructor->id])->saveOrFail();
    }

    return $sale;
}

test('an admin can block and unblock payouts with a reason without locking the instructor or releasing reservations', function (): void {
    $models = instructorPayoutFixture();
    $admin = $models['Admin'];
    $instructor = $models['Instructor'];
    $payouts = app(ManageInstructorPayouts::class);
    $payout = $payouts->create($admin, $instructor, instructorPayoutData());
    $page = Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->assertActionHidden('unblock_payouts')
        ->callAction('block_payouts', ['reason' => '   '])->assertHasActionErrors(['reason' => 'required']);
    expect($instructor->refresh()->payouts_blocked)->toBeFalse();
    $page->unmountAction()->callAction('block_payouts', ['reason' => '  Kiểm tra ngân hàng  '])
        ->assertNotified('Đã chặn chi trả.')->assertActionHidden('create_payout')
        ->assertSeeText('Đang hạn chế chi trả')->assertSeeText('Kiểm tra ngân hàng')
        ->assertActionVisible('unblock_payouts');
    expect($instructor->refresh()->status)->toBe('active')->and($instructor->payouts_blocked)->toBeTrue();
    expect(app(InstructorRevenueSummary::class)->calculate($instructor)['pending_payout'])->toBe('2');
    expect(fn () => $payouts->startBankTransfer($admin, $payout))->toThrow(DomainException::class, 'hạn chế chi trả');
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'user.payouts_blocked', 'actor_id' => $admin->id, 'subject_user_id' => $instructor->id, 'reason' => 'Kiểm tra ngân hàng',
    ]);

    $page->callAction('unblock_payouts', ['reason' => 'Đã đối chiếu'])->assertActionVisible('create_payout')
        ->assertDontSeeText('Kiểm tra ngân hàng');
    expect($instructor->refresh()->payouts_blocked)->toBeFalse()->and($payout->refresh()->status)->toBe('requested');
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'user.payouts_unblocked', 'actor_id' => $admin->id, 'subject_user_id' => $instructor->id, 'reason' => 'Đã đối chiếu',
    ]);
});

test('payout restrictions recheck the admin, instructor and intended state under lock', function (): void {
    $accounts = app(UserAccountGovernance::class);
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    expect(fn () => $accounts->setPayoutRestriction($admin, $instructor, true, '   '))->toThrow(InvalidArgumentException::class);
    expect(fn () => $accounts->setPayoutRestriction($admin, User::factory()->create(), true, 'Kiểm tra'))->toThrow(AuthorizationException::class);
    $accounts->setPayoutRestriction($admin, $instructor, true, 'Kiểm tra');
    expect(fn () => $accounts->setPayoutRestriction($admin, $instructor, true, 'Lặp'))->toThrow(InvalidArgumentException::class);
    User::query()->whereKey($admin->id)->update(['status' => 'locked']);
    expect(fn () => $accounts->setPayoutRestriction($admin, $instructor, false, 'Mở lại'))->toThrow(AuthorizationException::class);
    expect($instructor->refresh()->payouts_blocked)->toBeTrue();
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $instructor->id, 'reason' => 'Lặp']);
});

test('admins can customize the balance table and inspect registered payout accounts', function (): void {
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];
    $unregistered = User::factory()->instructor()->create();

    $page = Livewire::actingAs($fixture['Admin'])->test(ListInstructorBalances::class)
        ->assertCanSeeTableRecords([$instructor, $unregistered])
        ->assertSeeText('Quản lý cột')
        ->assertSeeText('Ngân hàng kiểm thử •••• 6789')
        ->assertDontSee('00123456789')
        ->assertSeeText('Chưa đăng ký');

    $columns = $page->get('tableColumns');
    $index = array_search('recipient', array_column($columns, 'name'), true);
    $columns[$index]['isToggled'] = false;
    $page->call('applyTableColumnManager', $columns)->assertDontSeeText('Ngân hàng kiểm thử •••• 6789');

    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->assertSeeText('00123456789')->assertSeeText('Giảng viên kiểm thử');
});

test('admins can filter instructor balances by each payout status and return to all instructors', function (): void {
    $ready = instructorPayoutFixture();
    $missingAccount = modelFixture('RevenueAllocation')['models']['Instructor'];
    $demoRecipient = modelFixture('RevenueAllocation')['models']['Instructor'];
    app(InstructorPayoutAccount::class)->activateDemoWallet($demoRecipient);

    $mislinked = instructorPayoutFixture();
    $blockedRecipient = User::factory()->instructor()->create(['payouts_blocked' => true]);
    $mislinked['RevenueAllocation']->forceFill(['instructor_id' => $blockedRecipient->id])->saveOrFail();

    $groups = [
        'payable' => [$ready['Instructor'], $demoRecipient],
        'awaiting_balance' => [User::factory()->instructor()->create()],
        'awaiting_account' => [$missingAccount],
        'restricted' => [
            User::factory()->instructor()->locked()->create(),
            User::factory()->instructor()->create(['payouts_blocked' => true]),
        ],
        'requires_review' => [$mislinked['Instructor'], $blockedRecipient],
    ];
    $instructors = collect($groups)->collapse();
    $page = Livewire::actingAs($ready['Admin'])->test(ListInstructorBalances::class)
        ->assertSet('activeTab', 'all')
        ->set('tableRecordsPerPage', 'all');

    foreach ($groups as $status => $matching) {
        $page->set('activeTab', $status)
            ->assertCanSeeTableRecords($matching)
            ->assertCanNotSeeTableRecords($instructors->diff($matching));
    }

    $page->set('activeTab', 'all')
        ->assertCanSeeTableRecords($instructors)
        ->assertCanNotSeeTableRecords([$ready['Admin']]);
});

test('a confirmed demo transfer debits Learnova and credits only the instructors own wallet once', function (): void {
    Notification::fake();
    $fixture = modelFixture('RevenueAllocation')['models'];
    $instructor = $fixture['Instructor'];
    $admin = $fixture['Admin'];
    $platform = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = (int) $platform->balance();
    $accounts = app(InstructorPayoutAccount::class);
    $other = $accounts->activateDemoWallet(User::factory()->instructor()->create());

    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)
        ->callAction('activate_demo_wallet')->assertNotified('Đã kích hoạt ví demo.')
        ->assertActionHidden('activate_demo_wallet');
    $wallet = $accounts->activateDemoWallet($instructor);
    expect($instructor->demoWallet()->count())->toBe(1);

    $data = ['amount' => '3', 'channel_account' => DemoWallet::PLATFORM, 'request_key' => (string) Str::uuid()];
    Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->mountAction('create_payout')->assertMountedActionModalSee($wallet->code)
        ->assertActionDataSet(['channel_account' => DemoWallet::PLATFORM])
        ->setActionData($data)->callMountedAction()->assertHasNoActionErrors()->assertNotified('Đã tạo lệnh chi trả.');
    $payout = $instructor->payouts()->sole();
    $payouts = app(ManageInstructorPayouts::class);
    expect($payout->method)->toBe(Payout::DEMO_WALLET)
        ->and($payouts->create($admin, $instructor, $data)->id)->toBe($payout->id)
        ->and($payout->destination_snapshot)->toBe(['wallet_code' => $wallet->code])
        ->and((int) $platform->balance())->toBe($openingBalance)
        ->and((int) $wallet->balance())->toBe(0);

    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])->callAction('send_confirmation_code');
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    expect(fn () => $payouts->confirm($admin, $payout, 'BANK-01', instructorPayoutReceipt(), $code))
        ->toThrow(DomainException::class, 'thao tác chuyển ví');
    $page->callAction('confirm_payout', data: ['code' => $code])
        ->assertHasNoActionErrors()->assertNotified('Đã xác nhận chi trả thành công.');
    expect(fn () => $payouts->confirmDemoWallet($admin, $payout, $code))->toThrow(DomainException::class);
    expect((int) $platform->balance())->toBe($openingBalance - 3)
        ->and((int) $wallet->balance())->toBe(3)->and((int) $other->balance())->toBe(0)
        ->and(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('1');
    $this->assertDatabaseHas('payouts', ['id' => $payout->id, 'status' => 'succeeded', 'external_reference' => 'DEMO-'.$payout->payout_number]);
    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)
        ->assertSeeText($wallet->code)->assertSeeText('Số dư mô phỏng 3 ₫')->assertDontSeeText($other->code);
});

test('demo transfers require an active sandbox recipient and enough funds in the platform wallet', function (): void {
    Notification::fake();
    $fixture = modelFixture('FinancialAdjustment')['models'];
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $accounts = app(InstructorPayoutAccount::class);
    $data = ['amount' => '2', 'channel_account' => DemoWallet::PLATFORM, 'request_key' => (string) Str::uuid()];
    expect(fn () => $accounts->activateDemoWallet($admin))->toThrow(HttpException::class);
    expect(fn () => $service->create($admin, $instructor, $data))->toThrow(DomainException::class, 'kích hoạt');
    $wallet = $accounts->activateDemoWallet($instructor);
    $this->app->detectEnvironment(fn (): string => 'production');
    expect(fn () => $accounts->activateDemoWallet($instructor))->toThrow(HttpException::class);
    expect(fn () => $service->create($admin, $instructor, $data))->toThrow(DomainException::class, 'thử nghiệm');
    $this->app->detectEnvironment(fn (): string => 'testing');

    $platform = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = (int) $platform->balance();
    $extra = $openingBalance + 1;
    $fixture['FinancialAdjustment']->forceFill(['kind' => 'manual', 'instructor_delta' => $extra, 'basis_delta' => $extra])->save();
    $payout = $service->create($admin, $instructor, [...$data, 'amount' => (string) $extra]);
    $service->sendConfirmationCode($admin, $payout);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $instructor->forceFill(['payouts_blocked' => true])->save();
    expect(fn () => $service->confirmDemoWallet($admin, $payout, $code))->toThrow(DomainException::class, 'hạn chế');
    $instructor->forceFill(['payouts_blocked' => false])->save();
    $fixture['Payment']->forceFill(['reconciliation_status' => 'required'])->save();
    expect(fn () => $service->confirmDemoWallet($admin, $payout, $code))->toThrow(DomainException::class, 'đủ điều kiện');
    $fixture['Payment']->forceFill(['reconciliation_status' => 'none'])->save();
    expect(fn () => $service->confirmDemoWallet($admin, $payout, $code))->toThrow(DomainException::class, 'không đủ số dư');
    expect($payout->refresh()->status)->toBe('requested');
    $service->cancel($admin, $payout, 'Hủy lệnh thử nghiệm');
    expect((int) $platform->balance())->toBe($openingBalance)->and((int) $wallet->balance())->toBe(0);
});

test('an admin reserves eligible VND from the instructor balance and duplicate submissions return the same payout', function (): void {
    $fixture = instructorPayoutFixture();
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
    $this->assertDatabaseHas('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.created', 'correlation_key' => $instructor->payout_account['registration_id']]);

    $service = app(ManageInstructorPayouts::class);
    expect($service->create($admin, $instructor, $data)->id)->toBe($payout->id);
    expect(fn () => $service->create($admin, $instructor, [...$data, 'amount' => '1']))
        ->toThrow(DomainException::class, 'Lệnh này đã được tạo');
    expect(fn () => $service->create($admin, $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'vượt số dư');
    expect($instructor->payouts()->count())->toBe(1);
});

test('the form shows the registered recipient and reserves the entire balance to that account', function (): void {
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];

    Livewire::actingAs($fixture['Admin'])->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->mountAction('create_payout')
        ->assertFormFieldExists('channel_account', fn (Select $field): bool => $field->getOptions()['SOURCE-01'] === 'SOURCE-01')
        ->assertActionDataSet(['bank_name' => 'Ngân hàng kiểm thử', 'account_number' => '00123456789', 'account_holder' => 'Giảng viên kiểm thử'])
        ->set('mountedActions.0.data.channel_account', 'SOURCE-01')
        ->callAction(TestAction::make('use_available')->schemaComponent('amount'))
        ->assertActionDataSet(['amount' => '4'])
        ->callMountedAction()
        ->assertNotified('Đã tạo lệnh chi trả.');

    $payout = $instructor->payouts()->sole();
    expect($payout->destination_snapshot)->toBe($instructor->payout_account)
        ->and($payout->channel_account)->toBe('SOURCE-01')
        ->and($payout->amount)->toBe('4.00');
});

test('payout creation uses the registered account even when the input contains different recipient details', function (): void {
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $data = [...instructorPayoutData(), 'bank_name' => 'Other bank', 'account_number' => '999999', 'account_holder' => 'Other holder'];
    $payout = $service->create($fixture['Admin'], $instructor, $data);
    $original = $instructor->payout_account;
    $instructor->forceFill(['payout_account' => [...$original, 'account_number' => '0066', 'registration_id' => (string) Str::uuid()]])->saveOrFail();

    expect($payout->refresh()->destination_snapshot)->toBe($original)
        ->and($service->create($fixture['Admin'], $instructor, $data)->id)->toBe($payout->id);
    expect(fn () => $service->create($fixture['Admin'], $instructor, [...$data, 'registration_id' => $instructor->payout_account['registration_id']]))
        ->toThrow(DomainException::class, 'Lệnh này đã được tạo');
    expect(fn () => $service->create($fixture['Admin'], $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'Tài khoản nhận đã thay đổi');
    expect($instructor->payouts()->count())->toBe(1);
});

test('a payout requires a saved recipient even with previous payout history', function (): void {
    $fixture = modelFixture('PayoutItem')['models'];
    $instructor = $fixture['Instructor'];
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);

    Livewire::actingAs($admin)->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->assertSee('Chờ giảng viên lưu tài khoản nhận tiền')
        ->assertActionHidden('create_payout');
    expect(fn () => $service->create($admin, $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'chưa lưu tài khoản');
    expect(fn () => $service->sendConfirmationCode($admin, $fixture['Payout']))
        ->toThrow(DomainException::class, 'Cần đối soát');
    expect($instructor->payouts()->count())->toBe(1);
});

test('an instructor can save a payout account immediately without email and the registration is audited', function (): void {
    Notification::fake();
    $instructor = User::factory()->instructor()->create();
    app(UserAccountGovernance::class)->updateProfile(User::factory()->admin()->create(), $instructor, [
        'email' => 'updated@example.test',
        'payout_account' => ['account_number' => '999'],
    ]);
    expect($instructor->refresh()->payout_account)->toBeNull();
    $recipient = ['bank_name' => 'ACB', 'account_number' => '0009876543', 'account_holder' => 'Nguyen An'];

    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)
        ->callAction('payout_account', data: $recipient)
        ->assertHasNoActionErrors()
        ->assertNotified('Đã lưu tài khoản nhận tiền.')
        ->assertActionDoesNotExist('confirm_payout_account');
    Notification::assertNothingSent();
    expect($instructor->refresh()->payout_account)->toMatchArray($recipient)
        ->and($instructor->pending_payout_account)->toBeNull();
    $log = $instructor->performedAuditLogs()->where('action', 'payout_account.saved')->sole();
    expect($log->after_data)->toMatchArray(['account_last_four' => '6543', 'bank_name' => 'ACB', 'registration_id' => $instructor->payout_account['registration_id']])
        ->not->toHaveKey('account_number');
});

test('saving a new account applies it to future payouts and preserves the recipient of an open payout', function (): void {
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];
    $original = $instructor->payout_account;
    $payouts = app(ManageInstructorPayouts::class);
    $open = $payouts->create($fixture['Admin'], $instructor, instructorPayoutData());
    $instructor->forceFill(['pending_payout_account' => ['recipient' => [...$original, 'account_number' => '00111']]])->saveOrFail();
    $recipient = ['bank_name' => 'ACB', 'account_number' => '00099', 'account_holder' => 'Nguyen An'];
    $page = Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class);

    $page->callAction('payout_account', data: $recipient)->assertHasNoActionErrors();
    $saved = $instructor->refresh()->payout_account;
    expect($saved)->toMatchArray($recipient);
    expect($saved['registration_id'])->not->toBe($original['registration_id']);
    expect($instructor->pending_payout_account)->toBeNull();
    expect($open->refresh()->destination_snapshot)->toBe($original);

    $page->callAction('payout_account', data: $recipient)->assertHasNoActionErrors();
    $newPayout = $payouts->create($fixture['Admin'], $instructor, [...instructorPayoutData(), 'registration_id' => $saved['registration_id']]);
    expect($newPayout->destination_snapshot)->toBe($saved);
    expect($instructor->performedAuditLogs()->where('action', 'payout_account.saved')->count())->toBe(1);
});

test('bank account changes are limited to active instructors', function (string $role, string $status): void {
    $user = User::factory()->create(['role' => $role, 'status' => $status]);
    $accounts = app(InstructorPayoutAccount::class);

    expect(fn () => $accounts->save($user, ['bank_name' => 'ACB', 'account_number' => '123', 'account_holder' => 'An']))
        ->toThrow(HttpException::class);
    expect($user->refresh()->payout_account)->toBeNull();
})->with([['admin', 'active'], ['student', 'active'], ['instructor', 'locked']]);

test('a legacy transfer can be settled only when its recorded recipient matches the registered account', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData());
    $legacy = $payout->destination_snapshot;
    unset($legacy['registration_id']);
    $payout->forceFill(['destination_snapshot' => $legacy])->saveOrFail();

    $service->requestBankReconciliation($admin, $payout);
    $service->sendConfirmationCode($admin, $payout);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $registered = $instructor->payout_account;
    $instructor->forceFill(['payout_account' => [...$registered, 'account_number' => '0099']])->saveOrFail();
    expect(fn () => $service->confirm($admin, $payout, 'LEGACY-01', instructorPayoutReceipt(), $code))
        ->toThrow(DomainException::class, 'Cần đối soát');
    expect($payout->refresh()->status)->toBe('unknown');

    $instructor->forceFill(['payout_account' => $registered])->saveOrFail();
    $service->confirm($admin, $payout, 'LEGACY-01', instructorPayoutReceipt(), $code);
    expect($payout->refresh()->status)->toBe('succeeded')
        ->and($payout->destination_snapshot)->toBe($legacy);
});

test('the source account dropdown includes accounts from successful payouts in the current environment', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData('1'));
    config(['services.payouts.source_accounts.sandbox' => '']);
    $this->actingAs($admin);
    $openForm = fn () => Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])->mountAction('create_payout');

    $openForm()->assertMountedActionModalDontSee('SOURCE-01')
        ->assertMountedActionModalSee('Chưa có tài khoản chuyển tiền.');
    $service->startBankTransfer($admin, $payout);
    $service->sendConfirmationCode($admin, $payout);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $service->confirm($admin, $payout, 'BANK-SOURCE', instructorPayoutReceipt(), $code);
    $openForm()->assertMountedActionModalSee('SOURCE-01');

    $payout->forceFill(['environment' => 'production'])->saveOrFail();
    $openForm()->assertMountedActionModalDontSee('SOURCE-01');
});

test('an account configured only for production cannot reserve sandbox funds', function (): void {
    config(['services.payouts.source_accounts.production' => 'PRODUCTION-01']);
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];
    $data = [...instructorPayoutData(), 'channel_account' => 'PRODUCTION-01'];

    Livewire::actingAs($fixture['Admin'])->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->callAction('create_payout', data: $data)
        ->assertHasActionErrors(['channel_account']);

    expect(fn () => app(ManageInstructorPayouts::class)->create($fixture['Admin'], $instructor, $data))
        ->toThrow(DomainException::class, 'chọn tài khoản chuyển tiền trong danh sách');
    expect($instructor->payouts()->exists())->toBeFalse();
});

test('an invalid bank account number leaves the saved recipient intact', function (): void {
    $instructor = instructorPayoutFixture()['Instructor'];
    $original = $instructor->payout_account;

    Livewire::actingAs($instructor)->test(InstructorRevenueOverview::class)
        ->callAction('payout_account', data: ['bank_name' => 'ACB', 'account_number' => '12x', 'account_holder' => 'An'])
        ->assertHasActionErrors(['account_number' => 'regex']);

    expect($instructor->refresh()->payout_account)->toBe($original);
});

test('payout eligibility excludes held and sandbox funds in the wrong environment and applies effective adjustments', function (): void {
    $platform = DemoWallet::findOrFail(DemoWallet::PLATFORM);
    $openingBalance = (int) $platform->balance();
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
    expect((int) $platform->balance())->toBe($openingBalance);
    $fixture['Payment']->forceFill(['environment' => 'sandbox', 'provider' => 'momo'])->save();
    expect((int) $platform->balance())->toBe($openingBalance);
});

test('the instructor dashboard hides an unreliable balance and restores it after the allocation is corrected', function (): void {
    $fixture = instructorPayoutFixture();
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
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);

    User::query()->whereKey($instructor->id)->update(['payouts_blocked' => true]);

    expect(fn () => $service->create($fixture['Admin'], $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'đang bị hạn chế');
    expect($instructor->payouts()->exists())->toBeFalse();
});

test('a mislinked allocation hides the balance and blocks new payouts for both instructors', function (): void {
    $fixture = instructorPayoutFixture();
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

test('inconsistent settlement amounts hide the balance and prevent new reservations', function (string $model, array $changes): void {
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];
    $fixture[$model]->forceFill($changes)->saveOrFail();
    $summary = app(InstructorRevenueSummary::class);

    expect($summary->calculate($instructor))->toMatchArray([
        'requires_review' => true, 'earned' => null, 'available' => null, 'paid' => null, 'pending_payout' => null,
    ]);
    expect($summary->withPayoutStatus(User::query())->findOrFail($instructor->id)->payout_status)->toBe('requires_review');
    expect($summary->eligibleAllocations()->whereKey($fixture['RevenueAllocation']->id)->exists())->toBeFalse();
    expect(fn () => app(ManageInstructorPayouts::class)->create($fixture['Admin'], $instructor, instructorPayoutData()))
        ->toThrow(DomainException::class, 'Dữ liệu số dư cần được kiểm tra');
    $this->assertDatabaseMissing('payouts', ['instructor_id' => $instructor->id]);
})->with([
    'inflated allocation' => ['RevenueAllocation', [
        'basis_amount' => 1000000, 'instructor_amount' => 700000, 'platform_amount' => 300000, 'rounding_delta' => 0,
    ]],
    'payment differs from order' => ['Payment', ['amount' => 6]],
    'order differs from payment and allocation' => ['Order', ['list_price' => 6, 'amount' => 6]],
]);

test('only admins can hold and release an allocation and an open transfer cannot settle during a dispute', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $allocation = $fixture['RevenueAllocation'];
    $service = app(ManageInstructorPayouts::class);
    $summary = app(InstructorRevenueSummary::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData());
    $service->startBankTransfer($admin, $payout);
    $service->sendConfirmationCode($admin, $payout);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    expect(fn () => app(ManageRevenueDisputes::class)->change($instructor, $allocation, true, 'Test'))
        ->toThrow(AuthorizationException::class);

    $page = Livewire::actingAs($admin)->withoutLazyLoading()->test(RevenueAllocationsHistoryTableWidget::class)
        ->callAction(TestAction::make('dispute')->table($allocation), ['reason' => 'Đang kiểm tra'])
        ->assertHasNoActionErrors()->assertTableColumnStateSet('availability_status', 'disputed', $allocation->refresh());
    expect($summary->calculate($instructor))->toMatchArray(['earned' => '4', 'available' => '0', 'pending_payout' => '2']);
    expect(fn () => $service->create($admin, $instructor, instructorPayoutData('1')))->toThrow(DomainException::class)
        ->and(fn () => $service->confirm($admin, $payout, 'HOLD', instructorPayoutReceipt(), $code))->toThrow(DomainException::class, 'đủ điều kiện');

    additionalInstructorSale($instructor);
    expect($summary->calculate($instructor)['available'])->toBe('4');

    $page->callAction(TestAction::make('resolveDispute')->table($allocation), ['reason' => 'Đã kiểm tra'])
        ->assertHasNoActionErrors();
    expect($summary->calculate($instructor)['available'])->toBe('6');
    $this->assertDatabaseHas('audit_logs', ['allocation_id' => $allocation->id, 'actor_id' => $admin->id, 'action' => 'revenue.disputed']);
    $this->assertDatabaseHas('audit_logs', ['allocation_id' => $allocation->id, 'reason' => 'Đã kiểm tra', 'action' => 'revenue.dispute_resolved']);
});

test('instructor history shows a negative balance after an adjustment but never negative availability', function (): void {
    config(['course-basic.enabled' => true]);
    $fixture = disputedPaidSaleFixture();

    $this->actingAs($fixture['Instructor'])->get(route('instructor.payouts.index'))
        ->assertOk()
        ->assertSeeText('-2 ₫')
        ->assertViewHas('overview', fn (array $data): bool => $data['remaining'] === '-2 ₫' && $data['available'] === '0 ₫');
});

test('a reduction on a disputed paid sale caps new reservations and is rechecked before confirmation', function (): void {
    $fixture = disputedPaidSaleFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $summary = app(InstructorRevenueSummary::class);
    additionalInstructorSale($instructor);

    expect($summary->calculate($instructor))->toMatchArray(['earned' => '6', 'paid' => '4', 'available' => '2']);
    expect(fn () => $service->create($admin, $instructor, instructorPayoutData('3')))
        ->toThrow(DomainException::class, 'vượt số dư khả dụng');
    $this->assertDatabaseMissing('payouts', ['instructor_id' => $instructor->id, 'status' => 'requested']);

    $reserved = $service->create($admin, $instructor, instructorPayoutData('2'));
    expect($summary->withPayoutStatus(User::query())->findOrFail($instructor->id)->payout_status)->toBe('awaiting_balance');
    expect($summary->calculate($instructor))->toMatchArray(['available' => '0', 'pending_payout' => '2']);
    $service->startBankTransfer($admin, $reserved);
    Notification::fake();
    $service->sendConfirmationCode($admin, $reserved);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $fixture['FinancialAdjustment']->forceFill(['instructor_delta' => -3, 'basis_delta' => -3])->saveOrFail();

    expect(fn () => $service->confirm($admin, $reserved, 'OVER-LIMIT', instructorPayoutReceipt(), $code))
        ->toThrow(DomainException::class, 'đủ điều kiện');
    $this->assertDatabaseHas('payouts', ['id' => $reserved->id, 'status' => 'processing', 'paid_at' => null]);
});

test('immature revenue cannot cover a shortfall in eligible funds when starting a reserved transfer', function (): void {
    $fixture = disputedPaidSaleFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    additionalInstructorSale($instructor);
    $immature = additionalInstructorSale($instructor);
    $immature['RevenueAllocation']->forceFill(['eligible_at' => now()->addDay()])->saveOrFail();
    $payout = $service->create($admin, $instructor, instructorPayoutData('4'));

    app(ManageRevenueDisputes::class)->change($admin, $fixture['RevenueAllocation'], false, 'Đã đối soát');
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))
        ->toMatchArray(['remaining' => '6', 'pending_payout' => '4', 'available' => '0']);
    expect(fn () => $service->startBankTransfer($admin, $payout))->toThrow(DomainException::class, 'đủ điều kiện');
    expect($payout->refresh()->status)->toBe('requested');
});

test('an open transfer cannot be confirmed after the original payment amount changes', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $service->startBankTransfer($admin, $payout);
    $service->sendConfirmationCode($admin, $payout);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $fixture['Payment']->forceFill(['amount' => 6])->saveOrFail();

    expect(fn () => $service->confirm($admin, $payout, 'INVALID-AMOUNT', instructorPayoutReceipt(), $code))
        ->toThrow(DomainException::class, 'đủ điều kiện');
    $this->assertDatabaseHas('payouts', ['id' => $payout->id, 'status' => 'processing', 'paid_at' => null]);
    $this->assertDatabaseMissing('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.confirmed']);
});

test('an assigned admin can finish a bank transfer and the instructor is notified once', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $owner = $fixture['Admin'];
    $next = User::factory()->admin()->create();
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($owner, $fixture['Instructor'], instructorPayoutData());
    $service->startBankTransfer($owner, $payout);
    $owner->forceFill(['status' => 'locked'])->saveOrFail();
    $service->takeOver($next, $payout, 'Bàn giao hồ sơ');
    $service->sendConfirmationCode($next, $payout->refresh());
    $notice = Notification::sent($next, PayoutConfirmationCode::class)->sole();
    $service->confirm($next, $payout, 'BANK-HANDOVER', instructorPayoutReceipt(), $notice->code);
    expect($payout->refresh()->confirmed_by)->toBe($next->id)->and($payout->created_by)->toBe($owner->id);
    Notification::assertSentToTimes($fixture['Instructor'], DecisionNotification::class, 1);
});

test('the creator confirms a transfer with an emailed code and receipt and the ledger records it once', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $this->actingAs($admin);
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData());

    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])
        ->assertActionHidden('send_confirmation_code')
        ->assertActionHidden('confirm_payout')
        ->assertActionHidden('cancel_payout')
        ->callAction('start_bank_transfer')
        ->assertActionHidden('start_bank_transfer')
        ->callAction('send_confirmation_code')
        ->assertNotified('Đã gửi mã xác nhận qua email.');

    $notice = Notification::sent($admin, PayoutConfirmationCode::class)->sole();

    $page->mountAction('confirm_payout')
        ->set('mountedActions.0.data.external_reference', 'BANK-TRANSFER-01')
        ->set('mountedActions.0.data.code', $notice->code === '999999' ? '999998' : '999999')
        ->set('mountedActions.0.data.evidence', instructorPayoutReceipt())
        ->callMountedAction()
        ->assertNotified('Mã xác nhận sai hoặc đã hết hạn.');

    expect($payout->refresh()->status)->toBe('processing');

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
    $download = TestAction::make('download_evidence')->table($payout);
    Livewire::actingAs($instructor)->test(PayoutHistoryTableWidget::class)->callAction($download)->assertFileDownloaded();
    $other = User::factory()->instructor()->create();
    expect(Gate::forUser($other)->denies('downloadEvidence', $payout))->toBeTrue();
    Livewire::actingAs($other)->test(PayoutHistoryTableWidget::class)->mountAction($download)->assertActionNotMounted($download);

    Storage::disk('local')->put($payout->evidence_key, 'different receipt');
    Livewire::actingAs($instructor)->test(PayoutHistoryTableWidget::class)->mountAction($download)->assertStatus(409);
    $this->assertDatabaseHas('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.confirmed']);

    $balance = app(InstructorRevenueSummary::class)->calculate($instructor);
    expect($balance['paid'])->toBe('2')
        ->and($balance['pending_payout'])->toBe('0')
        ->and($balance['available'])->toBe('2');

    expect(fn () => $service->cancel($admin, $payout, 'Ngân hàng báo lỗi'))
        ->toThrow(AuthorizationException::class);
});

test('an interrupted bank transfer stays reserved across sessions and cannot be restarted or cancelled by another admin', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $other = User::factory()->admin()->create();
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData('4'));

    expect(fn () => $service->cancel($other, $payout, 'Chưa chuyển'))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->startBankTransfer($other, $payout))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->sendConfirmationCode($admin, $payout))->toThrow(DomainException::class, 'bắt đầu chuyển khoản');
    $service->startBankTransfer($admin, $payout);
    $this->assertDatabaseHas('audit_logs', [
        'payout_id' => $payout->id, 'actor_id' => $admin->id, 'action' => 'payout.approved',
        'from_status' => 'requested', 'to_status' => 'processing',
    ]);
    $this->travel(2)->days();
    Livewire::actingAs($other)->test(ViewPayout::class, ['record' => $payout->id])
        ->assertSeeText('Không chuyển tiền lần nữa')
        ->assertActionHidden('start_bank_transfer')
        ->assertActionHidden('request_bank_reconciliation')
        ->assertActionHidden('cancel_payout')
        ->assertActionHidden('cancel_after_bank_review');

    expect(fn () => $service->startBankTransfer($admin, $payout))->toThrow(DomainException::class)
        ->and(fn () => $service->cancel($other, $payout, 'Chưa chuyển'))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->cancel($admin, $payout, 'Chưa chuyển'))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->sendConfirmationCode($admin, $payout, forCancellation: true))->toThrow(DomainException::class)
        ->and(fn () => $service->create($other, $instructor, instructorPayoutData('4')))->toThrow(DomainException::class, 'vượt số dư');
    Notification::assertNothingSent();
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))
        ->toMatchArray(['pending_payout' => '4', 'available' => '0', 'paid' => '0']);

    Livewire::actingAs($admin)->test(ViewPayout::class, ['record' => $payout->id])
        ->callAction('request_bank_reconciliation')
        ->assertSeeText('Nếu ngân hàng chưa xác nhận kết quả cuối cùng, giữ nguyên lệnh.')
        ->assertActionHidden('start_bank_transfer');
    $this->assertDatabaseHas('audit_logs', [
        'payout_id' => $payout->id, 'action' => 'payout.reconciliation_requested',
        'from_status' => 'processing', 'to_status' => 'unknown',
    ]);
    expect(fn () => $service->cancelAfterBankReview($other, $payout, 'Sai lệnh', true, '123456'))->toThrow(AuthorizationException::class);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('0');

    $service->sendConfirmationCode($admin, $payout);
    $confirmation = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    expect(fn () => $service->cancelAfterBankReview($admin, $payout, 'Sai mã', true, $confirmation))
        ->toThrow(DomainException::class, 'Mã xác nhận sai');
    $service->sendConfirmationCode($admin, $payout, forCancellation: true);
    $cancellation = Notification::sent($admin, PayoutConfirmationCode::class)->last()->code;
    $service->confirm($admin, $payout, 'BANK-RECOVERED', instructorPayoutReceipt(), $confirmation);
    expect(fn () => $service->cancelAfterBankReview($admin, $payout, 'Tab cũ', true, $cancellation))
        ->toThrow(DomainException::class, 'đang đối soát');
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))
        ->toMatchArray(['pending_payout' => '0', 'available' => '0', 'paid' => '4']);
    $this->assertDatabaseMissing('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.cancelled']);
});

test('a bank review requires explicit verification and cannot release a transfer with a recorded reference', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $service->requestBankReconciliation($admin, $payout);
    Livewire::actingAs($admin)->test(ViewPayout::class, ['record' => $payout->id])
        ->callAction('cancel_after_bank_review', data: [])
        ->assertHasActionErrors(['verified_unpaid', 'reason', 'code']);
    $service->sendConfirmationCode($admin, $payout, forCancellation: true);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    expect(fn () => $service->cancelAfterBankReview($admin, $payout, 'Chưa rõ', false, $code))->toThrow(DomainException::class)
        ->and(fn () => $service->cancelAfterBankReview($admin, $payout, ' ', true, $code))->toThrow(DomainException::class);

    $payout->fresh()->forceFill(['external_reference' => 'RECORDED'])->saveOrFail();
    expect(fn () => $service->cancelAfterBankReview($admin, $payout, 'Chưa chi', true, $code))->toThrow(DomainException::class);
    $this->assertDatabaseHas('payouts', ['id' => $payout->id, 'status' => 'unknown']);
});

test('cancelling a failed bank transfer makes the reserved amount available again', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $this->actingAs($admin);
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $instructor, instructorPayoutData('4'));

    Livewire::test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->assertSee('0 ₫')
        ->assertSee('Đang chờ số dư khả dụng')
        ->assertActionHidden('create_payout');

    $page = Livewire::test(ViewPayout::class, ['record' => $payout->id])
        ->callAction('start_bank_transfer')
        ->callAction('request_bank_reconciliation')
        ->assertActionHidden('cancel_payout')
        ->mountAction('cancel_after_bank_review')
        ->assertMountedActionModalSee($payout->payout_number)
        ->assertMountedActionModalSee('SOURCE-01')
        ->callAction(TestAction::make('send_cancellation_code')->schemaComponent('code'))
        ->assertNotified('Đã gửi mã hủy lệnh qua email.');
    $notice = Notification::sent($admin, PayoutConfirmationCode::class)->sole();
    expect($notice->forCancellation)->toBeTrue();
    expect($notice->toMail($admin)->subject)->toBe('Mã hủy lệnh chi trả '.$payout->payout_number);
    $page->setActionData(['reason' => 'Ngân hàng từ chối giao dịch.', 'verified_unpaid' => true, 'code' => $notice->code])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Đã hủy lệnh và giải phóng số dư đang giữ.');
    $this->assertDatabaseHas('audit_logs', [
        'payout_id' => $payout->id, 'actor_id' => $admin->id, 'action' => 'payout.cancelled',
        'from_status' => 'unknown', 'to_status' => 'cancelled', 'reason' => 'Ngân hàng từ chối giao dịch.',
    ]);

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
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $instructor = $fixture['Instructor'];
    $service = app(ManageInstructorPayouts::class);
    $first = $service->create($admin, $instructor, instructorPayoutData());
    $second = $service->create($admin, $instructor, instructorPayoutData());

    $service->startBankTransfer($admin, $first);
    $service->startBankTransfer($admin, $second);
    $service->sendConfirmationCode($admin, $first);
    $firstCode = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;
    $service->confirm($admin, $first, 'SAME-BANK-REFERENCE', instructorPayoutReceipt(), $firstCode);

    $service->sendConfirmationCode($admin, $second);
    $secondCode = Notification::sent($admin, PayoutConfirmationCode::class)->last()->code;
    expect(fn () => $service->confirm($admin, $second, 'SAME-BANK-REFERENCE', instructorPayoutReceipt(), $secondCode))
        ->toThrow(DomainException::class, 'Mã giao dịch đã được ghi nhận');

    expect($second->refresh()->status)->toBe('processing')
        ->and(Storage::disk('local')->allFiles('payout-evidence/'.$second->id))->toBe([]);
    Storage::disk('local')->assertExists($first->refresh()->evidence_key);
    $this->assertDatabaseMissing('audit_logs', ['payout_id' => $second->id, 'action' => 'payout.confirmed']);
});

test('a payout rejects invalid VND amounts without reserving any balance', function (string $amount): void {
    $fixture = instructorPayoutFixture();
    $instructor = $fixture['Instructor'];

    expect(fn () => app(ManageInstructorPayouts::class)->create($fixture['Admin'], $instructor, instructorPayoutData($amount)))
        ->toThrow(DomainException::class, 'Nhập số tiền chi trả hợp lệ theo VND nguyên.');

    $this->assertDatabaseMissing('payouts', ['instructor_id' => $instructor->id]);
    $this->assertDatabaseMissing('payout_items', ['allocation_id' => $fixture['RevenueAllocation']->id]);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor)['available'])->toBe('4');
})->with(['zero' => '0', 'negative' => '-1', 'fractional dong' => '1.5', 'too many digits' => '100000000000000000']);

test('a confirmation code expires after ten minutes and a newly issued code can settle the reservation', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $payout = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $service->startBankTransfer($admin, $payout);
    $service->sendConfirmationCode($admin, $payout);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;

    $this->travel(10)->minutes();
    expect(fn () => $service->confirm($admin, $payout, 'BANK-001', instructorPayoutReceipt(), $code))
        ->toThrow(DomainException::class, 'Mã xác nhận sai hoặc đã hết hạn.');

    $this->assertDatabaseHas('payouts', ['id' => $payout->id, 'status' => 'processing', 'evidence_key' => null, 'paid_at' => null]);
    $this->assertDatabaseMissing('audit_logs', ['payout_id' => $payout->id, 'action' => 'payout.confirmed']);
    expect(Storage::disk('local')->allFiles('payout-evidence/'.$payout->id))->toBe([]);

    $service->sendConfirmationCode($admin, $payout);
    $newCode = Notification::sent($admin, PayoutConfirmationCode::class)->last()->code;
    $service->confirm($admin, $payout, 'BANK-001', instructorPayoutReceipt(), $newCode);
    $this->assertDatabaseHas('payouts', ['id' => $payout->id, 'status' => 'succeeded', 'external_reference' => 'BANK-001']);
});

test('requests for payout codes are limited per admin and resume after one minute', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $first = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $second = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $service->startBankTransfer($admin, $first);
    $service->startBankTransfer($admin, $second);
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $service->sendConfirmationCode($admin, $first);
    }

    expect(fn () => $service->sendConfirmationCode($admin, $second))
        ->toThrow(DomainException::class, 'Đã gửi quá nhiều mã.');
    Notification::assertSentToTimes($admin, PayoutConfirmationCode::class, 3);

    $this->travel(60)->seconds();
    $service->sendConfirmationCode($admin, $second);
    Notification::assertSentToTimes($admin, PayoutConfirmationCode::class, 4);
});

test('a code issued for one payout cannot confirm another reservation by the same admin', function (): void {
    Notification::fake();
    $fixture = instructorPayoutFixture();
    $admin = $fixture['Admin'];
    $service = app(ManageInstructorPayouts::class);
    $first = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $second = $service->create($admin, $fixture['Instructor'], instructorPayoutData());
    $service->startBankTransfer($admin, $first);
    $service->startBankTransfer($admin, $second);
    $service->sendConfirmationCode($admin, $first);
    $code = Notification::sent($admin, PayoutConfirmationCode::class)->sole()->code;

    expect(fn () => $service->confirm($admin, $second, 'BANK-002', instructorPayoutReceipt(), $code))
        ->toThrow(DomainException::class, 'Mã xác nhận sai hoặc đã hết hạn.');

    $this->assertDatabaseHas('payouts', ['id' => $second->id, 'status' => 'processing', 'external_reference' => null]);
    $this->assertDatabaseMissing('audit_logs', ['payout_id' => $second->id, 'action' => 'payout.confirmed']);
    expect(Storage::disk('local')->allFiles('payout-evidence/'.$second->id))->toBe([]);
});

test('held revenue first becomes available at the eligibility timestamp', function (): void {
    $fixture = instructorPayoutFixture();
    $eligibleAt = $fixture['RevenueAllocation']->eligible_at;
    $summary = app(InstructorRevenueSummary::class);

    $this->travelTo($eligibleAt->copy()->subSecond());
    expect($summary->calculate($fixture['Instructor'])['available'])->toBe('0');

    $this->travelTo($eligibleAt);
    expect($summary->calculate($fixture['Instructor'])['available'])->toBe('4');
});

test('a payout reserves the full amount when an adjustment takes effect exactly at eligibility', function (): void {
    $fixture = modelFixture('FinancialAdjustment')['models'];
    $instructor = $fixture['Instructor'];
    app(InstructorPayoutAccount::class)->activateDemoWallet($instructor);
    $this->travelTo('2026-11-25 00:00:00.123456');
    $fixture['RevenueAllocation']->forceFill(['eligible_at' => now()])->save();
    $fixture['FinancialAdjustment']->forceFill([
        'kind' => 'manual', 'instructor_delta' => 1, 'basis_delta' => 1, 'effective_at' => now(),
    ])->save();

    $payout = app(ManageInstructorPayouts::class)->create($fixture['Admin'], $instructor, [
        'request_key' => (string) Str::uuid(), 'amount' => '5', 'channel_account' => DemoWallet::PLATFORM,
    ]);

    $this->assertDatabaseHas('payout_items', [
        'payout_id' => $payout->id, 'allocation_id' => $fixture['RevenueAllocation']->id, 'amount' => '5.00',
    ]);
    expect(app(InstructorRevenueSummary::class)->calculate($instructor))
        ->toMatchArray(['earned' => '5', 'available' => '0', 'pending_payout' => '5']);
});

test('only an active admin can manage payouts and only the creator can request a confirmation code', function (): void {
    $fixture = instructorPayoutFixture();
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
