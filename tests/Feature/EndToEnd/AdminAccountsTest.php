<?php

use App\Filament\Pages\SystemAuditLog;
use App\Filament\Resources\Instructors\Pages\CreateInstructor;
use App\Filament\Resources\Instructors\Pages\EditInstructor;
use App\Filament\Resources\Instructors\Pages\ListInstructors;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo('2050-05-14 03:00:00');
});

test('admin account changes control login and leave an inspectable audit trail through deletion', function (
    string $role, string $resource, string $create, string $list, string $edit, array $confirmation,
): void {
    $admin = User::factory()->admin()->create();
    $credentials = ['email' => $role.'@learnova.test', 'password' => 'ValidPass123!'];
    $profile = ['name' => 'Nguyễn Minh', 'role' => $role, 'status' => 'active', ...$credentials];
    $this->actingAs($admin)->get(route("filament.admin.resources.{$resource}.index"))
        ->assertSee(route("filament.admin.resources.{$resource}.create"));
    Livewire::test($create)->fillForm($profile)->call('create')->assertHasNoFormErrors();
    $account = User::query()->where('email', $credentials['email'])->sole();
    $view = route("filament.admin.resources.{$resource}.view", $account);
    Livewire::test($edit, ['record' => $account->id])->fillForm(['name' => 'Nguyễn Minh Anh', 'password' => ''])
        ->call('save')->assertHasNoFormErrors();
    $this->get($view)->assertSeeText(['Nguyễn Minh Anh', $account->email]);

    Livewire::test($list)->searchTable(strtoupper($account->email))
        ->assertCanSeeTableRecords([$account])->assertCanNotSeeTableRecords([$admin])
        ->callTableAction('lock', $account, data: ['reason' => 'Xác minh thông tin hồ sơ'])
        ->assertHasNoTableActionErrors();
    $this->post(route('filament.admin.auth.logout'))->assertRedirect();
    $this->post(route('login.store'), $credentials)->assertSessionHasErrors('email');
    $this->assertGuest();

    Livewire::actingAs($admin)->test($list)->filterTable('status', 'locked')
        ->assertCanSeeTableRecords([$account])->callTableAction('unlock', $account->refresh())
        ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$account]);
    $this->post(route('filament.admin.auth.logout'))->assertRedirect();
    $this->post(route('login.store'), $credentials)->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($account);
    $this->get(route('filament.admin.pages.admin-dashboard'))->assertForbidden();

    Livewire::actingAs($admin)->test($list)->callTableAction('delete', $account->refresh(), data: $confirmation)
        ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$account]);
    $this->assertSoftDeleted($account);
    $this->get($view)->assertRedirectToRoute("filament.admin.resources.{$resource}.index");
    $subject = $role === 'student' ? 'user' : 'instructor';
    $lock = AuditLog::query()->where('subject_user_id', $account->id)->where('action', $subject.'.locked')->sole();
    Livewire::test(SystemAuditLog::class)->filterTable('actor', $admin)->searchTable($subject.'.locked')
        ->assertCanSeeTableRecords([$lock])->mountAction(TestAction::make('view')->table($lock))
        ->assertMountedActionModalSee(['active', 'locked', 'Xác minh thông tin hồ sơ']);
    $this->assertDatabaseHas('audit_logs', [
        'subject_user_id' => $account->id, 'actor_id' => $admin->id, 'action' => $subject.'.unlocked',
    ]);
})->with([
    'student' => ['student', 'students', CreateUser::class, ListUsers::class, EditUser::class, ['confirm_delete' => true]],
    'instructor' => ['instructor', 'instructors', CreateInstructor::class, ListInstructors::class, EditInstructor::class, []],
]);

test('promoting a student moves their profile and registration between the two admin lists and reports', function (): void {
    Livewire::withoutLazyLoading();
    $student = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $oldProfile = route('filament.admin.resources.students.view', $student);
    $report = route('filament.admin.pages.user-stats');
    $this->actingAs($admin)->get($oldProfile)->assertSeeText($student->email);
    $this->get($report)->assertSeeTextInOrder(['Học viên mới', '1', 'Giảng viên mới', '0']);

    Livewire::test(ListUsers::class)->callTableAction('changeRole', $student, data: ['role' => 'instructor'])
        ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$student]);
    $this->get($oldProfile)->assertRedirectToRoute('filament.admin.resources.students.index');
    Livewire::test(ListInstructors::class)->searchTable($student->email)->assertCanSeeTableRecords([$student]);
    $this->get(route('filament.admin.resources.instructors.view', $student))->assertSeeText($student->email);
    Livewire::withoutLazyLoading();
    $this->get($report)->assertSeeTextInOrder(['Học viên mới', '0', 'Giảng viên mới', '1']);
    $this->assertDatabaseHas('audit_logs', [
        'actor_id' => $admin->id, 'subject_user_id' => $student->id, 'action' => 'user.role_changed',
    ]);
});
