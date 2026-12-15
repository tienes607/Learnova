<x-layouts.auth.split title="Đăng nhập - Learnova">
    <div>
        <h2 class="text-2xl font-bold tracking-tight text-zinc-900">
            Chào mừng trở lại
        </h2>
        <p class="mt-2 text-sm text-zinc-600">
            Đăng nhập để tiếp tục hành trình truyền cảm hứng.
        </p>

        @if (session('status'))
            <div
                role="alert"
                data-test="login-status-alert"
                class="mt-5 flex items-start gap-3 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
            >
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                </svg>
                <p class="font-medium">{{ session('status') }}</p>
            </div>
        @endif


        <form method="POST" action="{{ route('login.store') }}" novalidate class="mt-6 space-y-5">
            @csrf

            <div>
                <label for="email" class="block text-sm font-semibold text-zinc-800">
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
                        'mt-2 block w-full rounded-sm border bg-white px-4 py-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-2',
                        'border-red-500 focus:border-red-500 focus:ring-red-500/20' => $errors->has('email'),
                        'border-zinc-300 focus:border-zinc-900 focus:ring-zinc-900/10' => ! $errors->has('email'),
                    ])
                />
                @error('email')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="block text-sm font-semibold text-zinc-800">
                        Mật khẩu
                    </label>
                    <button type="button" id="toggle-password" aria-controls="password" hidden
                        class="cursor-pointer text-xs font-medium text-zinc-600 hover:text-zinc-900 hover:underline">
                        Hiện mật khẩu
                    </button>
                </div>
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
                        'mt-2 block w-full rounded-sm border bg-white px-4 py-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-2',
                        'border-red-500 focus:border-red-500 focus:ring-red-500/20' => $errors->has('password') || $errors->has('email'),
                        'border-zinc-300 focus:border-zinc-900 focus:ring-zinc-900/10' => ! $errors->has('password') && ! $errors->has('email'),
                    ])
                />
                <p id="password-spacing" role="status" hidden class="mt-1.5 text-sm text-red-600">
                    Mật khẩu có khoảng trắng ở đầu hoặc cuối. Hãy kiểm tra lại nếu bạn vừa sao chép.
                </p>
                @error('password')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="mt-2 flex justify-end">
                    <a
                        href="{{ route('password.request') }}"
                        class="text-xs font-medium text-zinc-600 transition-colors hover:text-zinc-900 hover:underline"
                    >
                        Quên mật khẩu?
                    </a>
                </div>
            </div>

            <div class="space-y-4 pt-1">
                <button
                    type="submit"
                    class="w-full cursor-pointer rounded-sm border border-zinc-300 bg-white px-4 py-3 text-sm font-semibold text-zinc-900 transition-colors hover:border-zinc-900 hover:bg-zinc-900 hover:text-white focus:outline-none focus:ring-2 focus:ring-zinc-900/20"
                >
                    Đăng nhập
                </button>

                <a
                    href="{{ route('register') }}"
                    class="block w-full rounded-sm border border-zinc-300 bg-white px-4 py-3 text-center text-sm font-semibold text-zinc-900 transition-colors hover:border-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-zinc-900/15"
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
                toggle.addEventListener('click', () => {
                    const reveal = password.type === 'password';
                    password.type = reveal ? 'text' : 'password';
                    toggle.textContent = reveal ? 'Ẩn mật khẩu' : 'Hiện mật khẩu';
                });
                password.addEventListener('input', () => {
                    spacing.hidden = password.value === password.value.trim();
                });
            })();
        </script>
    </div>
</x-layouts.auth.split>
