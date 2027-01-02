<x-layouts.auth.split title="Đăng ký tài khoản mới - Learnova">
    <div>
        <p class="text-sm font-semibold tracking-[0.16em] text-brand uppercase">Learnova Studio</p>
        <h2 class="mt-3 font-heading text-heading-2 tracking-tight text-ink">
            Đăng ký tài khoản mới
        </h2>

        @if (session('success'))
            <div
                role="alert"
                data-test="register-success-alert"
                class="mt-5 flex items-start gap-3 rounded-xl border border-success/20 bg-success-bg px-4 py-3.5 text-sm text-success"
            >
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-success" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                </svg>
                <div class="flex-1">
                    <p class="font-semibold">{{ session('success') }}</p>
                    <p class="mt-1 text-success">
                        Tài khoản học viên đã được tạo.
                        <a href="{{ route('login') }}" class="font-semibold underline underline-offset-2 hover:text-emerald-950">
                            Đăng nhập ngay
                        </a>
                    </p>
                </div>
            </div>
        @endif


        <form method="POST" action="{{ route('register.store') }}" novalidate class="mt-6 space-y-5">
            @csrf

            <div>
                <label for="name" class="block text-sm font-semibold text-ink">
                    Họ và tên
                </label>
                <input
                    id="name"
                    name="name"
                    value="{{ is_string(old('name')) ? old('name') : '' }}"
                    maxlength="255"
                    autofocus
                    autocomplete="name"
                    placeholder="Nguyễn Minh Anh"
                    aria-describedby="name-hint"
                    @class([
                        'learnova-control mt-2',
                        'border-danger focus:border-danger' => $errors->has('name'),
                    ])
                />
                <p id="name-hint" class="mt-1.5 text-xs text-muted">Nếu để trống, tên sẽ lấy theo phần đầu của email.</p>
                @error('name')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="email" class="block text-sm font-semibold text-ink">
                    Email
                </label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ is_string(old('email')) ? old('email') : '' }}"
                    required
                    autocomplete="email"
                    placeholder="minhanh@learnova.vn"
                    @class([
                        'learnova-control mt-2',
                        'border-danger focus:border-danger' => $errors->has('email'),
                    ])
                />
                @error('email')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-semibold text-ink">
                    Mật khẩu
                </label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    required
                    autocomplete="new-password"
                    placeholder="••••••••••••"
                    @class([
                        'learnova-control mt-2',
                        'border-danger focus:border-danger' => $errors->has('password'),
                    ])
                />
                @error('password')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-ink">
                    Xác nhận mật khẩu
                </label>
                <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    required
                    autocomplete="new-password"
                    placeholder="••••••••••••"
                    @class([
                        'learnova-control mt-2',
                        'border-danger focus:border-danger' => $errors->has('password_confirmation'),
                    ])
                />
                @error('password_confirmation')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <button
                type="submit"
                class="learnova-primary mt-2 w-full"
            >
                Đăng ký
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-muted">
            Đã có tài khoản?
            <a href="{{ route('login') }}" class="font-semibold text-brand hover:text-brand-hover hover:underline">
                Đăng nhập
            </a>
        </p>
    </div>
</x-layouts.auth.split>
