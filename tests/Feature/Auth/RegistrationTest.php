<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('account creation is only available through the authenticated admin panel', function (): void {
    $this->get('/register')->assertNotFound();
    $this->get(route('filament.admin.resources.students.create'))
        ->assertRedirect(route('filament.admin.auth.login'));
});

test('a deleted student retains ownership of their email when an admin tries to register it again', function (): void {
    $student = User::factory()->create(['email' => 'reserved@example.test']);
    $student->delete();

    Livewire::actingAs(User::factory()->admin()->create())->test(CreateUser::class)
        ->fillForm(['name' => 'New student', 'email' => 'RESERVED@example.test', 'password' => 'NewPass123!', 'status' => 'active'])
        ->call('create')->assertHasFormErrors(['email' => 'unique']);

    $this->assertSoftDeleted($student);
    $this->assertDatabaseMissing('users', ['email' => 'reserved@example.test', 'deleted_at' => null]);
});

test('an admin creates an active student with the default role and a hashed password', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(CreateUser::class)
        ->fillForm([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'SecretPass123!',
            'status' => 'active',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'test@example.com')->firstOrFail();
    $this->assertDatabaseHas('audit_logs', ['action' => 'user.role_assigned', 'subject_user_id' => $user->id, 'actor_id' => auth()->id()]);
    expect($user->role)->toBe('student')
        ->and($user->status)->toBe('active')
        ->and(Hash::check('SecretPass123!', $user->password))->toBeTrue();
});
