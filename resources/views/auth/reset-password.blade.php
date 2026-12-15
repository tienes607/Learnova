<x-layouts.auth.split title="Đặt mật khẩu mới - Learnova">
    <div>
        <p class="text-sm font-semibold tracking-[0.16em] text-brand uppercase">Learnova Studio</p>
        <h2 class="mt-3 font-heading text-heading-2 tracking-tight text-ink">
            Đặt mật khẩu mới
        </h2>
        <p class="mt-2 text-body text-muted">
            Tạo mật khẩu mới để tiếp tục sử dụng tài khoản của bạn.
        </p>


        <form method="POST" action="{{ route('password.update') }}" novalidate class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @if (filled($email))
                <input type="hidden" name="email" value="{{ $email }}">
            @else
                <div>
                    <label for="email" class="block text-sm font-semibold text-ink">
                        Email đăng ký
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
                </div>
            @endif
            @error('email')
                <p role="alert" class="mt-1.5 text-sm text-danger">{{ $message }}</p>
            @enderror

            <div>
                <label for="password" class="block text-sm font-semibold text-ink">
                    Mật khẩu mới
                </label>
                <div class="relative mt-2">
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autofocus
                        autocomplete="new-password"
                        placeholder="Nhập mật khẩu mới"
                        @class([
                            'learnova-control pr-11',
                            'border-danger focus:border-danger' => $errors->has('password'),
                        ])
                    />
                    <button
                        type="button"
                        data-toggle-password="password"
                        aria-label="Hiện hoặc ẩn mật khẩu mới"
                        class="absolute inset-y-0 right-0 flex items-center px-3 text-muted transition-colors hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    </button>
                </div>
                @error('password')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-ink">
                    Xác nhận mật khẩu mới
                </label>
                <div class="relative mt-2">
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Nhập lại mật khẩu mới"
                        @class([
                            'learnova-control pr-11',
                            'border-danger focus:border-danger' => $errors->has('password_confirmation'),
                        ])
                    />
                    <button
                        type="button"
                        data-toggle-password="password_confirmation"
                        aria-label="Hiện hoặc ẩn xác nhận mật khẩu mới"
                        class="absolute inset-y-0 right-0 flex items-center px-3 text-muted transition-colors hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    </button>
                </div>
                @error('password_confirmation')
                <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <a
                    href="{{ route('login') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand transition-colors hover:text-brand-hover hover:underline"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Quay lại đăng nhập</span>
                </a>
            </div>

            <button
                type="submit"
                class="learnova-primary w-full"
            >
                Xác nhận
            </button>
        </form>
    </div>

    <script>
        document.querySelectorAll('[data-toggle-password]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.getAttribute('data-toggle-password'));
                if (!input) {
                    return;
                }
                input.type = input.type === 'password' ? 'text' : 'password';
            });
        });
    </script>
</x-layouts.auth.split>
