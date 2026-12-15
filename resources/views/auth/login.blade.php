<x-layouts.auth.split title="Đăng nhập - Learnova">
    <div>
        <p class="text-sm font-semibold tracking-[0.16em] text-brand uppercase">Learnova Studio</p>
        <h2 class="mt-3 font-heading text-heading-2 tracking-tight text-ink">
            Chào mừng trở lại
        </h2>
        <p class="mt-2 text-body text-muted">
            Đăng nhập để tiếp tục hành trình truyền cảm hứng.
        </p>

        @if (session('status'))
            <div
                role="alert"
                data-test="login-status-alert"
                class="mt-5 flex items-start gap-3 rounded-xl border border-success/20 bg-success-bg px-4 py-3 text-sm text-success"
            >
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-success" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                </svg>
                <p class="font-medium">{{ session('status') }}</p>
            </div>
        @endif


        <form method="POST" action="{{ route('login.store') }}" novalidate class="mt-6 space-y-5">
            @csrf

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
                    autofocus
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
                <div class="relative mt-2">
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="Nhập mật khẩu"
                        aria-describedby="password-spacing"
                        autocapitalize="none"
                        spellcheck="false"
                        @class([
                            'learnova-control pr-11',
                            'border-danger focus:border-danger' => $errors->has('password') || $errors->has('email'),
                        ])
                    />
                    <button
                        type="button"
                        id="toggle-password"
                        aria-controls="password"
                        aria-label="Hiện mật khẩu"
                        hidden
                        class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center text-ink transition-colors hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand"
                    >
                        <svg data-password-eye class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg data-password-eye-off class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
                            <path d="m3 3 18 18" />
                            <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83" />
                            <path d="M9.88 5.09A10.8 10.8 0 0 1 12 4.88c5.15 0 8.57 4.02 9.94 6.12a1.9 1.9 0 0 1 0 2c-.56.86-1.45 2.03-2.65 3.1M6.61 6.61C4.56 7.75 3.08 9.48 2.06 11a1.9 1.9 0 0 0 0 2C3.43 15.1 6.85 19.12 12 19.12c1.39 0 2.65-.3 3.77-.78" />
                        </svg>
                    </button>
                </div>
                <p id="password-spacing" role="status" hidden class="mt-1.5 text-sm text-danger">
                    Mật khẩu có khoảng trắng ở đầu hoặc cuối. Hãy kiểm tra lại nếu bạn vừa sao chép.
                </p>
                @error('password')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror

                <div class="mt-2 flex justify-end">
                    <a
                        href="{{ route('password.request') }}"
                        class="text-xs font-semibold text-brand transition-colors hover:text-brand-hover hover:underline"
                    >
                        Quên mật khẩu?
                    </a>
                </div>
            </div>

            <div class="space-y-4 pt-1">
                <button
                    type="submit"
                    class="learnova-primary w-full"
                >
                    Đăng nhập
                </button>

                <a
                    href="{{ route('register') }}"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-lg border border-line bg-surface px-4 py-3 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Đăng ký
                </a>
            </div>
        </form>
        <script>
            (() => {
                const password = document.getElementById('password');
                const toggle = document.getElementById('toggle-password');
                const spacing = document.getElementById('password-spacing');

                toggle.hidden = false;
                const eye = toggle.querySelector('[data-password-eye]');
                const eyeOff = toggle.querySelector('[data-password-eye-off]');

                toggle.hidden = false;
                toggle.addEventListener('click', () => {
                    const reveal = password.type === 'password';
                    password.type = reveal ? 'text' : 'password';
                    const label = reveal ? 'Ẩn mật khẩu' : 'Hiện mật khẩu';
                    toggle.setAttribute('aria-label', label);
                    eye.hidden = reveal;
                    eyeOff.hidden = !reveal;
                    toggle.classList.toggle('text-brand', reveal);
                    toggle.classList.toggle('text-ink', !reveal);
                });
                password.addEventListener('input', () => {
                    spacing.hidden = password.value === password.value.trim();
                });
            })();
        </script>
    </div>
</x-layouts.auth.split>
