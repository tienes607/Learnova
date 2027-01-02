<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('guests are sent to login from every account settings route', function (string $method, string $route): void {
    $this->{$method}(route($route))->assertRedirectToRoute('login');
})->with([
    ['get', 'profile.edit'],
    ['put', 'profile.update'],
    ['put', 'profile.password.update'],
    ['get', 'profile.avatar'],
]);

test('students see their own profile without instructor fields', function (): void {
    $student = User::factory()->create(['name' => '<b>Nguyễn An</b>', 'phone' => '0912 345 678']);

    $this->actingAs($student)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('<b>Nguyễn An</b>')
        ->assertDontSee('<b>Nguyễn An</b>', false)
        ->assertSee($student->email)
        ->assertSee('0912 345 678')
        ->assertDontSee('Kinh nghiệm');
});

test('instructors use the studio page only while the studio is enabled', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)->get(route('profile.edit'))->assertRedirectToRoute('instructor.profile.edit');

    config(['course-basic.enabled' => false]);
    $this->get(route('profile.edit'))->assertOk()->assertSee('Kinh nghiệm');
});

test('a student can update contact details but not protected or instructor fields', function (): void {
    $student = User::factory()->create();

    $this->actingAs($student)->put(route('profile.update'), [
        'name' => '  Trần Bình  ',
        'phone' => '+84 912 345 678',
        'email' => 'attacker@example.com',
        'role' => 'admin',
        'status' => 'locked',
        'payouts_blocked' => true,
        'password' => 'changed-password',
        'bio' => 'Không được lưu',
    ])->assertRedirectToRoute('profile.edit')->assertSessionHas('status', 'Đã cập nhật hồ sơ.');

    $updated = $student->fresh();
    expect($updated->only(['name', 'phone', 'email', 'role', 'status', 'bio', 'password']))->toBe([
        'name' => 'Trần Bình',
        'phone' => '+84 912 345 678',
        'email' => $student->email,
        'role' => 'student',
        'status' => 'active',
        'bio' => null,
        'password' => $student->password,
    ])->and($updated->payouts_blocked)->toBeFalse();
});

test('an instructor can update their biography and experience', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)->put(route('profile.update'), [
        'name' => 'Lê Chi',
        'bio' => 'Tiểu sử mới',
        'experience' => 'Mười năm giảng dạy',
    ])->assertRedirectToRoute('instructor.profile.edit');

    expect($instructor->fresh()->only(['name', 'bio', 'experience']))->toBe([
        'name' => 'Lê Chi',
        'bio' => 'Tiểu sử mới',
        'experience' => 'Mười năm giảng dạy',
    ]);
});

test('invalid profile input is rejected with a Vietnamese message', function (array $input, string $field, string $message): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)->put(route('profile.update'), ['name' => 'Tên mới', ...$input])
        ->assertRedirectToRoute('instructor.profile.edit')
        ->assertSessionHasErrors([$field => $message]);

    expect($instructor->fresh()->name)->toBe($instructor->name);
})->with([
    'missing name' => [['name' => ' '], 'name', 'Vui lòng nhập họ và tên.'],
    'long name' => [['name' => str_repeat('a', 256)], 'name', 'Họ và tên không được vượt quá 255 ký tự.'],
    'bad phone' => [['phone' => 'abc'], 'phone', 'Số điện thoại không đúng định dạng.'],
    'long phone' => [['phone' => str_repeat('1', 33)], 'phone', 'Số điện thoại không được vượt quá 32 ký tự.'],
    'long bio' => [['bio' => str_repeat('a', 1001)], 'bio', 'Tiểu sử không được vượt quá 1000 ký tự.'],
    'long experience' => [['experience' => str_repeat('a', 2001)], 'experience', 'Kinh nghiệm không được vượt quá 2000 ký tự.'],
    'svg avatar' => [fn (): array => ['avatar' => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')], 'avatar', 'Ảnh đại diện phải có định dạng JPG, PNG hoặc WebP.'],
    'large avatar' => [fn (): array => ['avatar' => UploadedFile::fake()->image('a.png')->size(2049)], 'avatar', 'Ảnh đại diện không được vượt quá 2 MB.'],
]);

test('an uploaded avatar is stored and served only to its owner', function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);
    $student = User::factory()->create();

    $this->actingAs($student)->get(route('profile.avatar'))->assertNotFound();
    $this->put(route('profile.update'), [
        'name' => $student->name,
        'avatar' => UploadedFile::fake()->image('me.png'),
    ])->assertSessionHasNoErrors();

    Storage::disk('local')->assertExists($student->fresh()->avatar);
    $this->actingAs($student->fresh())->get(route('profile.avatar'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs(User::factory()->create())->get(route('profile.avatar'))->assertNotFound();
});

test('avatar paths outside the avatar directory are not served', function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);
    Storage::put('lesson-assets/secret.png', UploadedFile::fake()->image('secret.png')->getContent());
    $student = User::factory()->create(['avatar' => 'avatars/../lesson-assets/secret.png']);

    $this->actingAs($student)->get(route('profile.avatar'))->assertNotFound();
});

test('changing the password keeps this session and removes the user\'s other sessions', function (): void {
    $student = User::factory()->create(['remember_token' => 'old-token']);
    $other = User::factory()->create();
    foreach ([['stolen-session', $student->id], ['unrelated-session', $other->id]] as [$id, $userId]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => now()->timestamp]);
    }

    $this->actingAs($student)->withSession(['password_hash_web' => 'old-hash'])
        ->put(route('profile.password.update'), [
            'current_password' => 'LearnovaDemo!2026',
            'password' => 'new-secret-1',
            'password_confirmation' => 'new-secret-1',
        ])
        ->assertRedirectToRoute('profile.edit')
        ->assertSessionHas('status', 'Đã đổi mật khẩu.')
        ->assertSessionMissing('password_hash_web');

    $this->assertAuthenticatedAs($student);
    $this->assertDatabaseMissing('sessions', ['id' => 'stolen-session']);
    $this->assertDatabaseHas('sessions', ['id' => 'unrelated-session']);
    expect(Hash::check('new-secret-1', $student->fresh()->password))->toBeTrue()
        ->and($student->fresh()->remember_token)->not->toBe('old-token');

    $audit = AuditLog::query()->where('subject_user_id', $student->id)->sole();
    expect($audit->action)->toBe('user.password_changed')
        ->and($audit->actor_id)->toBe($student->id)
        ->and($audit->before_data)->toBeNull()
        ->and($audit->after_data)->toBeNull();
});

test('invalid password changes are rejected', function (array $input, string $field, string $message): void {
    $student = User::factory()->create();

    $this->actingAs($student)->put(route('profile.password.update'), [
        'current_password' => 'LearnovaDemo!2026',
        'password' => 'new-secret-1',
        'password_confirmation' => 'new-secret-1',
        ...$input,
    ])->assertRedirectToRoute('profile.edit')->assertSessionHasErrors([$field => $message]);

    expect($student->fresh()->password)->toBe($student->password);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $student->id]);
})->with([
    'wrong current password' => [['current_password' => 'wrong'], 'current_password', 'Mật khẩu hiện tại không đúng.'],
    'short password' => [['password' => 'abc12', 'password_confirmation' => 'abc12'], 'password', 'Mật khẩu mới phải có ít nhất 6 ký tự.'],
    'mismatched confirmation' => [['password_confirmation' => 'other'], 'password_confirmation', 'Xác nhận mật khẩu mới không khớp. Vui lòng nhập lại.'],
    'unchanged password' => [['password' => 'LearnovaDemo!2026', 'password_confirmation' => 'LearnovaDemo!2026'], 'password', 'Mật khẩu mới phải khác mật khẩu hiện tại.'],
]);

test('five wrong current passwords block further attempts', function (): void {
    $this->freezeTime();
    $student = User::factory()->create();
    $input = ['password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'];

    $this->actingAs($student);
    foreach (range(1, 5) as $attempt) {
        $this->put(route('profile.password.update'), [...$input, 'current_password' => 'wrong']);
    }

    $this->put(route('profile.password.update'), [...$input, 'current_password' => 'LearnovaDemo!2026'])
        ->assertSessionHasErrors(['current_password' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau 60 giây.']);
    expect($student->fresh()->password)->toBe($student->password);
});
