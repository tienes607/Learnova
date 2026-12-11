<?php

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('active staff can sign in to their own panel', function (string $panel): void {
    $user = User::factory()->create(['role' => $panel, 'password' => 'ValidPass123!']);
    Filament::setCurrentPanel($panel);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'ValidPass123!'])
        ->call('authenticate')->assertHasNoFormErrors()->assertRedirect();

    $this->assertAuthenticatedAs($user);
})->with(['admin', 'instructor']);

test('invalid credentials or an ineligible account leave the panel session unauthenticated', function (string $panel, string $role, string $status, string $password): void {
    $user = User::factory()->create(['role' => $role, 'status' => $status, 'password' => 'ValidPass123!']);
    Filament::setCurrentPanel($panel);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => $password])
        ->call('authenticate')->assertHasFormErrors(['email']);

    $this->assertGuest();
})->with([
    'wrong password' => ['admin', 'admin', 'active', 'WrongPass123!'],
    'locked administrator' => ['admin', 'admin', 'locked', 'ValidPass123!'],
    'locked instructor' => ['instructor', 'instructor', 'locked', 'ValidPass123!'],
    'administrator in instructor panel' => ['instructor', 'admin', 'active', 'ValidPass123!'],
    'instructor in admin panel' => ['admin', 'instructor', 'active', 'ValidPass123!'],
    'student in instructor panel' => ['instructor', 'student', 'active', 'ValidPass123!'],
    'student in admin panel' => ['admin', 'student', 'active', 'ValidPass123!'],
]);
