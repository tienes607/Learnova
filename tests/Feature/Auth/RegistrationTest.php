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
    expect($user->role)->toBe('student')
        ->and($user->status)->toBe('active')
        ->and(Hash::check('SecretPass123!', $user->password))->toBeTrue();
});
