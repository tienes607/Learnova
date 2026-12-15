<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function loginDestination(User $user, ?string $intendedUrl): string
    {
        if (! $intendedUrl) {
            return $this->homeUrl($user);
        }

        $path = trim((string) parse_url($intendedUrl, PHP_URL_PATH), '/');
        $panel = Str::before($path, '/');

        if (in_array($panel, ['admin', 'instructor'], true) && ! $user->hasPermission("panel.{$panel}")) {
            return $this->homeUrl($user);
        }

        if ($path === 'instructor' && $user->role === User::ROLE_INSTRUCTOR && config('course-basic.enabled') === true) {
            return route('instructor.courses.index');
        }

        return $intendedUrl;
    }

    public function homeUrl(User $user): string
    {
        return route(match (true) {
            $user->hasPermission('panel.admin') => 'filament.admin.pages.admin-dashboard',
            $user->role === 'instructor' && config('course-basic.enabled') === true => 'instructor.courses.index',
            $user->hasPermission('panel.instructor') => 'filament.instructor.pages.instructor-revenue-overview',
            default => 'home',
        });
    }

    /**
     * Determine whether an account with the given email already exists.
     */
    public function emailExists(string $email): bool
    {
        return User::withTrashed()
            ->where('email', $this->normalizeEmail($email))
            ->exists();
    }

    /**
     * Authenticate a user by email and password.
     *
     * @throws ValidationException
     */
    public function login(string $email, string $password, bool $remember = false, ?string $ipAddress = null): User
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $throttleKey = $this->loginThrottleKey($normalizedEmail, $ipAddress);

        $this->ensureLoginIsNotRateLimited($throttleKey);

        $user = User::query()
            ->where('email', $normalizedEmail)
            ->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => 'Email hoặc mật khẩu không đúng. Vui lòng nhập lại.',
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => 'Tài khoản của bạn hiện không hoạt động.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, $remember);

        return $user;
    }

    /**
     * Register a new student account in the database.
     *
     * @param  array{email: string, password: string, name?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function registerStudent(array $data): User
    {
        $email = $this->normalizeEmail($data['email']);

        if ($this->emailExists($email)) {
            throw ValidationException::withMessages([
                'email' => 'Email này đã tồn tại trong hệ thống.',
            ]);
        }

        $name = filled($data['name'] ?? null)
            ? trim((string) $data['name'])
            : Str::before($email, '@');

        try {
            $user = DB::transaction(function () use ($name, $email, $data): User {
                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($data['password']),
                ]);

                $user->role = User::ROLE_STUDENT;
                $user->status = User::STATUS_ACTIVE;
                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => 'Email này đã tồn tại trong hệ thống.',
            ]);
        }

        event(new Registered($user));

        return $user;
    }

    public function sendPasswordResetLink(string $email): void
    {
        Password::sendResetLink([
            'email' => $this->normalizeEmail($email),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    /**
     * Reset the user's password using a valid reset token.
     *
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $data
     *
     * @throws ValidationException
     */
    public function resetPassword(array $data): void
    {
        if (mb_strlen($data['password']) < 6) {
            throw ValidationException::withMessages([
                'password' => 'Mật khẩu mới phải có ít nhất 6 ký tự.',
            ]);
        }

        if ($data['password'] !== $data['password_confirmation']) {
            throw ValidationException::withMessages([
                'password_confirmation' => 'Xác nhận mật khẩu mới không khớp. Vui lòng nhập lại.',
            ]);
        }

        $email = $this->normalizeEmail($data['email']);

        $status = Password::broker()->reset(
            [
                'token' => $data['token'],
                'email' => $email,
                'status' => User::STATUS_ACTIVE,
                'password' => $data['password'],
                'password_confirmation' => $data['password_confirmation'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.',
            ]);
        }
    }

    /**
     * Normalize an email address for consistent lookup and persistence.
     */
    public function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * Ensure the login attempt is not rate limited.
     *
     * @throws ValidationException
     */
    private function ensureLoginIsNotRateLimited(string $throttleKey): void
    {
        if (! RateLimiter::tooManyAttempts($throttleKey, (int) config('auth.login_attempts_per_minute', 5))) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($throttleKey);

        throw ValidationException::withMessages([
            'email' => "Bạn đã thử đăng nhập quá nhiều lần. Vui lòng thử lại sau {$seconds} giây.",
        ]);
    }

    /**
     * Build the throttle key for failed login tracking.
     */
    private function loginThrottleKey(string $email, ?string $ipAddress): string
    {
        return Str::transliterate($email.'|'.($ipAddress ?? 'cli'));
    }
}
