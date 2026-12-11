<x-layouts.auth.split title="Đặt mật khẩu mới - Learnova">
    <div>
        <h2 class="text-2xl font-bold tracking-tight text-zinc-900">
            Đặt mật khẩu mới
        </h2>
        <p class="mt-2 text-sm text-zinc-600">
            Tạo mật khẩu mới để tiếp tục sử dụng tài khoản của bạn.
        </p>


        <form method="POST" action="{{ route('password.update') }}" novalidate class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @if (filled(old('email', $email)))
                <input type="hidden" name="email" value="{{ old('email', $email) }}">
            @else
                <div>
                    <label for="email" class="block text-sm font-semibold text-zinc-800">
                        Email đăng ký
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        required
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
            @endif

            <div>
                <label for="password" class="block text-sm font-semibold text-zinc-800">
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
                            'block w-full rounded-sm border bg-white py-3 pr-11 pl-4 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-2',
                            'border-red-500 focus:border-red-500 focus:ring-red-500/20' => $errors->has('password'),
                            'border-zinc-300 focus:border-zinc-900 focus:ring-zinc-900/10' => ! $errors->has('password'),
                        ])
                    />
                    <button
                        type="button"
                        data-toggle-password="password"
                        aria-label="Hiện hoặc ẩn mật khẩu mới"
                        class="absolute inset-y-0 right-0 flex items-center px-3 text-zinc-400 hover:text-zinc-700"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    </button>
                </div>
                @error('password')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-zinc-800">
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
                            'block w-full rounded-sm border bg-white py-3 pr-11 pl-4 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-2',
                            'border-red-500 focus:border-red-500 focus:ring-red-500/20' => $errors->has('password_confirmation'),
                            'border-zinc-300 focus:border-zinc-900 focus:ring-zinc-900/10' => ! $errors->has('password_confirmation'),
                        ])
                    />
                    <button
                        type="button"
                        data-toggle-password="password_confirmation"
                        aria-label="Hiện hoặc ẩn xác nhận mật khẩu mới"
                        class="absolute inset-y-0 right-0 flex items-center px-3 text-zinc-400 hover:text-zinc-700"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    </button>
                </div>
                @error('password_confirmation')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <a
                    href="{{ route('login') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-600 transition-colors hover:text-zinc-900 hover:underline"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Quay lại đăng nhập</span>
                </a>
            </div>

            <button
                type="submit"
                class="w-full cursor-pointer rounded-sm border border-zinc-300 bg-white px-4 py-3 text-sm font-semibold text-zinc-900 transition-colors hover:border-zinc-900 hover:bg-zinc-900 hover:text-white focus:outline-none focus:ring-2 focus:ring-zinc-900/20"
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
