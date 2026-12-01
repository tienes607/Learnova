<?php

use App\Filament\Pages\SystemAuditLog;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
});

test('admins can open the activity log and see recorded account actions', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Quản trị viên kiểm toán']);
    $student = User::factory()->create(['name' => 'Học viên cần kiểm tra']);
    $this->travelTo(now()->setDate(2040, 12, 1)->setTime(1, 30));
    app(UserAccountGovernance::class)->lock($admin, $student, 'Xác minh tài khoản');

    $this->actingAs($admin)->get(route('filament.admin.pages.system-audit-log'))
        ->assertSee('Nhật ký hoạt động')
        ->assertSee('01/12/2040 08:30:00')
        ->assertSee('user.locked')
        ->assertSee('Quản trị viên kiểm toán')
        ->assertSee('Học viên cần kiểm tra');
});

test('guests are redirected to the admin login', function (): void {
    $this->get(route('filament.admin.pages.system-audit-log'))
        ->assertRedirect(route('filament.admin.auth.login'));
});

test('signed-in users without admin privileges are forbidden from opening the activity log', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get(route('filament.admin.pages.system-audit-log'))
        ->assertForbidden();
})->with(['student', 'instructor']);

test('the activity log requires admin access on subsequent interactions', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $page = Livewire::test(SystemAuditLog::class);
    $admin->forceFill(['role' => 'student'])->saveOrFail();

    $page->set('tableSearch', 'user.locked')->assertForbidden();
});

test('activity search finds events for a deleted actor and sorts ties by newest record', function (): void {
    $actor = User::factory()->admin()->create(['email' => 'audit-former-admin@example.test']);
    $subject = User::factory()->create();
    $first = auditLogEntry($subject, 'user.locked', '2040-12-01 01:00:00', ['actor_id' => $actor->id]);
    $second = auditLogEntry($subject, 'user.unlocked', '2040-12-01 01:00:00', ['actor_id' => $actor->id]);
    $other = auditLogEntry($subject, 'system.audited', '2040-12-01 02:00:00');
    $actor->delete();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SystemAuditLog::class)
        ->searchTable('audit-former-admin@example.test')
        ->assertCanSeeTableRecords([$second, $first], inOrder: true)
        ->assertCanNotSeeTableRecords([$other])
        ->searchTable('system.audited')
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$first, $second])
        ->assertSee('Hệ thống');
});

test('date range includes the full calendar day in Vietnam', function (): void {
    $subject = User::factory()->create();
    $before = auditLogEntry($subject, 'audit.before', '2040-11-30 16:59:59.999999');
    $start = auditLogEntry($subject, 'audit.start', '2040-11-30 17:00:00.000000');
    $end = auditLogEntry($subject, 'audit.end', '2040-12-01 16:59:59.999999');
    $after = auditLogEntry($subject, 'audit.after', '2040-12-01 17:00:00.000000');
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SystemAuditLog::class)
        ->filterTable('occurred_at', ['from' => '2040-12-01', 'until' => '2040-12-01'])
        ->assertCanSeeTableRecords([$end, $start], inOrder: true)
        ->assertCanNotSeeTableRecords([$before, $after]);
});

test('activity details show the related records, status and escaped reason', function (): void {
    $subject = User::factory()->create(['name' => 'Tài khoản đã xóa']);
    $category = Category::factory()->create(['name' => 'Danh mục kiểm toán']);
    $event = auditLogEntry($subject, 'security', '2040-12-01 01:00:00', [
        'category_id' => $category->id,
        'from_status' => 'active',
        'to_status' => 'locked',
        'reason' => 'Lý do <chờ xác minh>',
        'before_data' => ['internal' => 'internal-snapshot-marker'],
        'evidence_key' => 'internal-evidence-marker',
    ]);
    $subject->delete();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SystemAuditLog::class)
        ->mountAction(TestAction::make('view')->table($event))
        ->assertMountedActionModalSee(['Tài khoản đã xóa', 'Danh mục kiểm toán', 'active', 'locked', 'Lý do <chờ xác minh>'])
        ->assertMountedActionModalDontSeeHtml('<chờ xác minh>')
        ->assertDontSee(['internal-snapshot-marker', 'internal-evidence-marker'], escape: false, stripInitialData: false);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function auditLogEntry(User $subject, string $action, string $occurredAt, array $attributes = []): AuditLog
{
    $log = new AuditLog;
    $log->forceFill($attributes + [
        'subject_user_id' => $subject->id,
        'action' => $action,
        'idempotency_key' => Str::uuid()->toString(),
        'occurred_at' => $occurredAt,
    ])->saveOrFail();

    return $log;
}
