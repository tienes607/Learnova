<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('creating students from the admin panel requires authentication', function (): void {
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

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response
        ->assertOk()
        ->assertSee('Đăng ký tài khoản mới')
        ->assertSee('Email')
        ->assertSee('Mật khẩu')
        ->assertSee('Xác nhận mật khẩu')
        ->assertSee('data-theme="learnova"', false)
        ->assertSee('learnova-control', false)
        ->assertSee('learnova-primary', false);
});

test('new users can register and see success alert', function () {
    Event::fake([Registered::class]);

    $response = $this->post(route('register.store'), [
        'role' => 'admin',
        'email' => 'minhanh@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '123456',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHas('success', 'Đăng ký tài khoản thành công!');

    $this->assertGuest();

    $this->assertDatabaseHas('users', [
        'email' => 'minhanh@learnova.vn',
        'name' => 'minhanh',
        'role' => 'student',
        'status' => 'active',
    ]);

    Event::assertDispatched(Registered::class);
});

test('registration success alert is rendered on the registration page', function () {
    $response = $this->followingRedirects()->post(route('register.store'), [
        'email' => 'student@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '123456',
    ]);

    $response
        ->assertOk()
        ->assertSee('Đăng ký tài khoản thành công!');
});

test('registration fails when email already exists in database', function () {
    User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $response = $this->from(route('register'))->post(route('register.store'), [
        'email' => 'MinhAnh@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '123456',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors([
            'email' => 'Email này đã tồn tại trong hệ thống.',
        ]);

    expect(User::where('email', 'minhanh@learnova.vn')->count())->toBe(1);
});

test('registration fails when password is under 6 characters', function () {
    $response = $this->from(route('register'))->post(route('register.store'), [
        'email' => 'new@learnova.vn',
        'password' => '12345',
        'password_confirmation' => '12345',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors([
            'password' => 'Mật khẩu phải có ít nhất 6 ký tự.',
        ]);

    $this->assertDatabaseMissing('users', [
        'email' => 'new@learnova.vn',
    ]);
});

test('registration fails when password confirmation does not match', function () {
    $response = $this->from(route('register'))->post(route('register.store'), [
        'email' => 'new@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '654321',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors([
            'password_confirmation' => 'Xác nhận mật khẩu không khớp.',
        ]);

    $this->assertDatabaseMissing('users', [
        'email' => 'new@learnova.vn',
    ]);
});

test('registration validates required fields when payload is empty', function () {
    $response = $this->from(route('register'))->post(route('register.store'), []);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors(['email', 'password', 'password_confirmation']);

    $this->assertGuest();
});

test('registration stores the submitted full name and rejects one that is too long', function (): void {
    $input = ['email' => 'hoten@example.test', 'password' => 'secret123', 'password_confirmation' => 'secret123'];

    $this->get(route('register'))->assertOk()->assertSee('name="name"', false);
    $this->post(route('register.store'), [...$input, 'name' => str_repeat('a', 256)])
        ->assertSessionHasErrors(['name' => 'Họ và tên không được vượt quá 255 ký tự.']);
    $this->post(route('register.store'), [...$input, 'name' => '  Nguyễn Minh Anh '])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['email' => 'hoten@example.test', 'name' => 'Nguyễn Minh Anh', 'role' => 'student']);
});
