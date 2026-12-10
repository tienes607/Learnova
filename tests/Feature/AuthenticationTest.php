<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
});

test('login renders the reference layout with a real post form and no unavailable reset link', function (): void {
    $this->get(route('login'))->assertOk()
        ->assertSee('Tri thức của bạn.')
        ->assertSee('Chào mừng trở lại')
        ->assertSee('autocomplete="current-password"', false)
        ->assertSee(route('login.store'))
        ->assertDontSee('Quên mật khẩu?');
});

test('active instructor logs in with a normalized email and an unchanged password', function (): void {
    $user = User::factory()->instructor()->create(['password' => '  Exact password!  ']);
    $this->withSession(['_token' => 'original-token']);
    $oldSessionId = session()->getId();

    $this->post(route('login.store'), [
        'email' => '  '.mb_strtoupper($user->email).'  ',
        'password' => '  Exact password!  ',
    ])->assertRedirect(route('instructor.courses.create'));

    $this->assertAuthenticatedAs($user, 'web');
    expect(session()->getId())->not->toBe($oldSessionId);
    expect($user->fresh()->role)->toBe('instructor');
});

test('active non instructors log in without receiving instructor access', function (string $role): void {
    config(['course-basic.enabled' => true]);
    $user = User::factory()->create(['role' => $role, 'password' => 'Correct-password!']);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Correct-password!'])
        ->assertRedirect(route('home'));
    $this->assertAuthenticatedAs($user);
    $this->get(route('instructor.courses.create'))->assertForbidden();
})->with(['student', 'admin']);

test('invalid locked and deleted accounts receive the same login error without flashing passwords', function (string $scenario): void {
    $user = User::factory()->instructor()->create(['password' => 'Correct-password!']);
    if ($scenario === 'locked') {
        $user->status = 'locked';
        $user->saveOrFail();
    }
    if ($scenario === 'deleted') {
        $user->delete();
    }

    $this->from(route('login'))->post(route('login.store'), [
        'email' => $scenario === 'unknown' ? 'unknown@example.test' : $user->email,
        'password' => $scenario === 'wrong password' ? 'Wrong-password!' : 'Correct-password!',
    ])->assertRedirect(route('login'))->assertSessionHasErrors([
        'email' => 'Email hoặc mật khẩu không chính xác, hoặc tài khoản không thể đăng nhập.',
    ])->assertSessionMissing('_old_input.password');
    $this->assertGuest('web');
})->with(['locked', 'deleted', 'unknown', 'wrong password']);

test('login rejects missing inputs and protected identity fields', function (): void {
    $this->post(route('login.store'), ['role' => 'instructor', 'status' => 'active', 'instructor_id' => 1])
        ->assertSessionHasErrors(['email', 'password', 'role', 'status', 'instructor_id']);
    $this->assertGuest();
});

test('login throttles the same normalized email and ip while allowing a different identity', function (): void {
    config(['auth.login_attempts_per_minute' => 2]);
    $this->post(route('login.store'), ['email' => 'Rate@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post(route('login.store'), ['email' => ' RATE@example.test ', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post(route('login.store'), ['email' => 'rate@example.test', 'password' => 'wrong'])
        ->assertTooManyRequests()->assertHeader('Retry-After')->assertSee('Vui lòng đợi một phút');
    $this->post(route('login.store'), ['email' => 'different@example.test', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');
});

test('logout invalidates session data and csrf token and cannot be called with get', function (): void {
    $user = User::factory()->instructor()->create();
    $this->actingAs($user)->withSession(['private_marker' => 'private', '_token' => 'previous-token'])
        ->post(route('logout'))->assertRedirect(route('login'))
        ->assertSessionMissing('private_marker');
    $this->assertGuest('web');
    expect(session()->token())->not->toBe('previous-token');
    $this->get(route('logout'))->assertMethodNotAllowed();
});

test('an instructor locked after login cannot use their existing course session', function (): void {
    config(['course-basic.enabled' => true]);
    $user = User::factory()->instructor()->create(['password' => 'Correct-password!']);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Correct-password!'])->assertRedirect();
    $user->status = 'locked';
    $user->saveOrFail();
    auth()->forgetGuards();

    $this->get(route('instructor.courses.create'))->assertForbidden();
});
