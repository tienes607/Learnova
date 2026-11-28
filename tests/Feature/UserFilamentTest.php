<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('admin can render student create page', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/students/create')
        ->assertOk()
        ->assertSee('Thông tin tài khoản')
        ->assertSee('Hồ sơ cá nhân');
});

test('admin can create a student from filament create page', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateUser::class)
        ->fillForm([
            'name' => 'Nguyen Van Test',
            'email' => 'student.create.test@learnova.test',
            'password' => 'SecretPass123!',
            'role' => 'student',
            'status' => 'active',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $student = User::query()
        ->where('email', 'student.create.test@learnova.test')
        ->first();

    expect($student)->not->toBeNull()
        ->and($student->name)->toBe('Nguyen Van Test')
        ->and($student->role)->toBe('student')
        ->and($student->status)->toBe('active');
});
