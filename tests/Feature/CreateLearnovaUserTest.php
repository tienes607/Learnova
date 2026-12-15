<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

test('operators can create production accounts with each role', function (string $role, string $permission): void {
    app()->instance('env', 'production');
    $password = Str::password(24);

    $this->artisan('learnova:create-user', [
        'email' => ' Operator@Example.com ', 'name' => ' Operator ', '--role' => $role,
    ])
        ->expectsQuestion('Mật khẩu', $password)
        ->expectsQuestion('Nhập lại mật khẩu', $password)
        ->doesntExpectOutputToContain($password)
        ->assertSuccessful();

    $user = User::where('email', 'operator@example.com')->firstOrFail();
    expect($user->name)->toBe('Operator');
    expect($user->role)->toBe($role);
    expect($user->isActive())->toBeTrue();
    expect($user->hasPermission($permission))->toBeTrue();
    expect(Hash::check($password, $user->password))->toBeTrue();
})->with([
    'admin' => ['admin', 'panel.admin'],
    'instructor' => ['instructor', 'panel.instructor'],
    'student' => ['student', 'orders.view-own'],
]);

test('existing accounts including deleted accounts are never overwritten', function (bool $deleted): void {
    $user = User::factory()->create(['email' => 'existing@example.com']);
    if ($deleted) {
        $user->delete();
    }
    $original = $user->fresh()->getAttributes();

    $this->artisan('learnova:create-user', [
        'email' => ' EXISTING@EXAMPLE.COM ', 'name' => 'Replacement', '--role' => 'admin',
    ])->assertFailed();

    expect($user->fresh()->getAttributes())->toBe($original);
})->with([false, true]);

test('invalid identity and roles cannot create accounts', function (array $input): void {
    $count = User::withTrashed()->count();

    $this->artisan('learnova:create-user', $input)->assertFailed();

    expect(User::withTrashed()->count())->toBe($count);
})->with([
    'invalid email' => [['email' => 'invalid', 'name' => 'Operator']],
    'blank name' => [['email' => 'new@example.com', 'name' => ' ']],
    'invalid role' => [['email' => 'new@example.com', 'name' => 'Operator', '--role' => 'owner']],
]);

test('weak or mismatched passwords do not create accounts', function (string $password, string $confirmation): void {
    $this->artisan('learnova:create-user', ['email' => 'new@example.com', 'name' => 'Operator'])
        ->expectsQuestion('Mật khẩu', $password)
        ->expectsQuestion('Nhập lại mật khẩu', $confirmation)
        ->assertFailed();

    $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
})->with([
    'short' => ['Ab1!', 'Ab1!'],
    'no mixed case' => ['abcdefghijk1!', 'abcdefghijk1!'],
    'no number' => ['Abcdefghijkl!', 'Abcdefghijkl!'],
    'no symbol' => ['Abcdefghijkl1', 'Abcdefghijkl1'],
    'mismatch' => ['Abcdefghijk1!', 'Different123!'],
]);

test('noninteractive execution fails without creating an account', function (): void {
    $this->artisan('learnova:create-user', [
        'email' => 'new@example.com', 'name' => 'Operator', '--no-interaction' => true,
    ])->expectsOutput('Hãy chạy trong terminal tương tác để nhập mật khẩu ẩn.')->assertFailed();

    $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
});
