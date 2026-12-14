<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
});

test('active instructor logs in with a normalized email and accesses instructor course authoring', function (): void {
    config(['course-basic.enabled' => true]);
    $user = User::factory()->instructor()->create(['password' => '  Exact password!  ']);
    $this->withSession(['_token' => 'original-token']);
    $oldSessionId = session()->getId();

    $this->post(route('login.store'), [
        'email' => '  '.mb_strtoupper($user->email).'  ',
        'password' => '  Exact password!  ',
    ])->assertRedirect(route('filament.instructor.pages.instructor-revenue-overview'));

    $this->assertAuthenticatedAs($user, 'web');
    expect(session()->getId())->not->toBe($oldSessionId);
    expect($user->fresh()->role)->toBe('instructor');

    $this->get(route('instructor.courses.create'))->assertOk();
});

test('active non instructors log in without receiving instructor course authoring access', function (string $role, string $destination): void {
    config(['course-basic.enabled' => true]);
    $user = User::factory()->create(['role' => $role, 'password' => 'Correct-password!']);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Correct-password!'])
        ->assertRedirectToRoute($destination);
    $this->assertAuthenticatedAs($user);
    $this->get(route('instructor.courses.create'))->assertForbidden();
})->with([
    'student' => ['student', 'home'],
    'admin' => ['admin', 'filament.admin.pages.admin-dashboard'],
]);

test('the shared login rejects system-managed identity fields', function (): void {
    $user = User::factory()->create(['password' => 'Correct-password!']);

    $this->from(route('login'))->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'Correct-password!',
        'role' => 'instructor',
        'status' => 'active',
        'instructor_id' => $user->id,
    ])->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['role', 'status', 'instructor_id'])
        ->assertSessionMissing('_old_input.password');

    $this->assertGuest();
});

test('login throttles repeated failed attempts for the same normalized email and ip while allowing a different identity', function (int $limit): void {
    config(['auth.login_attempts_per_minute' => $limit]);

    for ($attempt = 0; $attempt < $limit; $attempt++) {
        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $attempt % 2 === 0 ? 'Rate@example.test' : ' RATE@example.test ',
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Email hoặc mật khẩu không đúng. Vui lòng nhập lại.']);
    }

    $this->followingRedirects()
        ->from(route('login'))
        ->post(route('login.store'), ['email' => 'rate@example.test', 'password' => 'wrong-password'])
        ->assertOk()
        ->assertSee('Bạn đã thử đăng nhập quá nhiều lần.');

    $this->followingRedirects()
        ->from(route('login'))
        ->post(route('login.store'), ['email' => 'different@example.test', 'password' => 'wrong-password'])
        ->assertOk()
        ->assertSee('Email hoặc mật khẩu không đúng.');
})->with([5, 2]);

test('logout invalidates session data and csrf token and cannot be called with get', function (): void {
    $user = User::factory()->instructor()->create();
    $this->actingAs($user)->withSession(['private_marker' => 'private', '_token' => 'previous-token'])
        ->post(route('logout'))->assertRedirect(route('home'))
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

    $this->actingAs($user)
        ->get(route('instructor.courses.create'))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
    $this->assertGuest();
});
