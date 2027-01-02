<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ManageOwnAccount
{
    private const string AVATAR_DIRECTORY = 'avatars';

    private const int MAX_PASSWORD_ATTEMPTS = 5;

    /**
     * Resolve the settings page that matches the user's workspace.
     */
    public function settingsUrl(User $user): string
    {
        return $user->role === User::ROLE_INSTRUCTOR && config('course-basic.enabled') === true
            ? route('instructor.profile.edit')
            : route('profile.edit');
    }

    /**
     * Update the user's own profile. Replaced avatars are kept because the MVP has no purge policy.
     *
     * @param  array{name: string, phone?: ?string, bio?: ?string, experience?: ?string}  $data
     */
    public function updateProfile(User $user, array $data, ?UploadedFile $avatar = null): void
    {
        $avatarPath = $avatar === null ? null : Storage::putFile(self::AVATAR_DIRECTORY, $avatar);

        if ($avatarPath === false) {
            throw new RuntimeException('Không thể lưu ảnh đại diện.');
        }

        try {
            DB::transaction(function () use ($user, $data, $avatarPath): void {
                $account = User::query()->lockForUpdate()->findOrFail($user->getKey());
                $editable = $account->role === User::ROLE_INSTRUCTOR
                    ? ['name', 'phone', 'bio', 'experience']
                    : ['name', 'phone'];

                $account->fill(Arr::only($data, $editable));

                if ($avatarPath !== null) {
                    $account->avatar = $avatarPath;
                }

                $account->save();
            });
        } catch (Throwable $exception) {
            if ($avatarPath !== null) {
                Storage::delete($avatarPath);
            }

            throw $exception;
        }
    }

    /**
     * Change the user's own password and sign out their other stored sessions.
     *
     * @throws ValidationException
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword, string $currentSessionId): void
    {
        $throttleKey = 'change-password|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_PASSWORD_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'current_password' => "Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau {$seconds} giây.",
            ])->redirectTo($this->settingsUrl($user));
        }

        $changed = DB::transaction(function () use ($user, $currentPassword, $newPassword, $currentSessionId): bool {
            $account = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if (! Hash::check($currentPassword, $account->password)) {
                return false;
            }

            $account->forceFill([
                'password' => Hash::make($newPassword),
                'remember_token' => Str::random(60),
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->where('user_id', $account->id)
                    ->where('id', '!=', $currentSessionId)
                    ->delete();
            }

            $now = now();
            DB::table('audit_logs')->insert([
                'actor_id' => $account->id,
                'subject_user_id' => $account->id,
                'action' => 'user.password_changed',
                'idempotency_key' => 'user.password_changed-'.$account->id.'-'.Str::uuid(),
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            return true;
        });

        if (! $changed) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'current_password' => 'Mật khẩu hiện tại không đúng.',
            ])->redirectTo($this->settingsUrl($user));
        }

        RateLimiter::clear($throttleKey);
    }

    public function streamAvatar(User $user): StreamedResponse
    {
        $path = $user->avatar;

        abort_unless(
            is_string($path) && preg_match('/\A'.self::AVATAR_DIRECTORY.'\/[A-Za-z0-9_-]+\.[A-Za-z0-9]+\z/', $path) === 1,
            404,
        );
        abort_unless(Storage::exists($path), 404);

        $mime = Storage::mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return Storage::response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
