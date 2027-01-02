@props(['user'])

@use('App\Models\User')

@php
    $initials = mb_strtoupper(mb_substr(trim((string) $user->name), 0, 1, 'UTF-8'), 'UTF-8');
    $passwordFields = [
        'current_password' => ['Mật khẩu hiện tại', 'current-password', null],
        'password' => ['Mật khẩu mới', 'new-password', 'Ít nhất 6 ký tự và khác mật khẩu hiện tại.'],
        'password_confirmation' => ['Xác nhận mật khẩu mới', 'new-password', null],
    ];
@endphp

<div class="flex flex-col gap-6">
    @if (session('status'))
        <p role="status" class="rounded-panel bg-success-bg px-5 py-4 text-sm text-success">{{ session('status') }}</p>
    @endif

    <section aria-labelledby="profile-heading" class="min-w-0 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <h2 id="profile-heading" class="font-heading text-lg font-semibold">Thông tin cá nhân</h2>
        <p class="mt-1 text-xs leading-5 text-muted">Các trường có * là bắt buộc.</p>

        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-5">
            @csrf
            @method('PUT')

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <x-account.avatar :user="$user" :initials="$initials" class="size-20 text-2xl" />
                <x-form-field name="avatar" label="Ảnh đại diện" :hint="'JPG, PNG hoặc WebP, tối đa 2 MB. Để trống nếu muốn giữ ảnh hiện tại.'.($user->role === User::ROLE_INSTRUCTOR ? ' Ảnh hiển thị công khai trên trang khóa học của bạn.' : '')" class="min-w-0 flex-1">
                    <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" class="block w-full min-w-0 text-xs text-muted file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-line file:bg-surface file:px-4 file:py-3 file:font-semibold file:text-ink focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand" aria-invalid="{{ $errors->has('avatar') ? 'true' : 'false' }}" aria-describedby="avatar-hint{{ $errors->has('avatar') ? ' avatar-error' : '' }}">
                </x-form-field>
            </div>

            <x-form-field name="name" label="Họ và tên" required>
                <input id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="name" class="learnova-control" aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @error('name') aria-describedby="name-error" @enderror>
            </x-form-field>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-form-field name="email" label="Email" hint="Email dùng để đăng nhập và không thể thay đổi tại đây.">
                    <input id="email" type="email" value="{{ $user->email }}" readonly class="learnova-control bg-canvas text-muted" aria-describedby="email-hint">
                </x-form-field>
                <x-form-field name="phone" label="Số điện thoại">
                    <input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" maxlength="32" autocomplete="tel" placeholder="0912 345 678" class="learnova-control" aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}" @error('phone') aria-describedby="phone-error" @enderror>
                </x-form-field>
            </div>

            @if ($user->role === User::ROLE_INSTRUCTOR)
                @foreach ([
                    'bio' => ['Tiểu sử', 1000, 'Giới thiệu ngắn về bản thân.'],
                    'experience' => ['Kinh nghiệm', 2000, 'Kinh nghiệm giảng dạy và lĩnh vực chuyên môn.'],
                ] as $field => [$label, $maxLength, $placeholder])
                    <x-form-field :name="$field" :label="$label" hint="Hiển thị công khai trên trang khóa học của bạn.">
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="4" maxlength="{{ $maxLength }}" placeholder="{{ $placeholder }}" class="learnova-control resize-y" aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" aria-describedby="{{ $field }}-hint{{ $errors->has($field) ? ' '.$field.'-error' : '' }}">{{ old($field, $user->{$field}) }}</textarea>
                    </x-form-field>
                @endforeach
            @endif

            <button type="submit" class="learnova-primary">Lưu hồ sơ</button>
        </form>
    </section>

    <section aria-labelledby="password-heading" class="min-w-0 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <h2 id="password-heading" class="font-heading text-lg font-semibold">Đổi mật khẩu</h2>

        <form method="POST" action="{{ route('profile.password.update') }}" class="mt-6 space-y-5">
            @csrf
            @method('PUT')

            @foreach ($passwordFields as $field => [$label, $autocomplete, $hint])
                <x-form-field :name="$field" :label="$label" :hint="$hint" required>
                    <input id="{{ $field }}" name="{{ $field }}" type="password" required autocomplete="{{ $autocomplete }}" class="learnova-control" aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" aria-describedby="{{ trim(($hint ? $field.'-hint' : '').($errors->has($field) ? ' '.$field.'-error' : '')) }}">
                </x-form-field>
            @endforeach

            <button type="submit" class="learnova-primary">Đổi mật khẩu</button>
        </form>
    </section>
</div>
