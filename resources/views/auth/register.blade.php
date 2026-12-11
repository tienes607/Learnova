<x-layouts.auth.split title="Đăng ký tài khoản mới - Learnova">
    <div>
        <h2 class="text-2xl font-bold tracking-tight text-zinc-900">
            Đăng ký tài khoản mới
        </h2>

        @if (session('success'))
            <div
                role="alert"
                data-test="register-success-alert"
                class="mt-5 flex items-start gap-3 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm text-emerald-900"
            >
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                </svg>
                <div class="flex-1">
                    <p class="font-semibold">{{ session('success') }}</p>
                    <p class="mt-1 text-emerald-800">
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
                <label for="password" class="block text-sm font-semibold text-zinc-800">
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
                        'mt-2 block w-full rounded-sm border bg-white px-4 py-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-2',
                        'border-red-500 focus:border-red-500 focus:ring-red-500/20' => $errors->has('password'),
                        'border-zinc-300 focus:border-zinc-900 focus:ring-zinc-900/10' => ! $errors->has('password'),
                    ])
                />
                @error('password')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-zinc-800">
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
                        'mt-2 block w-full rounded-sm border bg-white px-4 py-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-2',
                        'border-red-500 focus:border-red-500 focus:ring-red-500/20' => $errors->has('password_confirmation'),
                        'border-zinc-300 focus:border-zinc-900 focus:ring-zinc-900/10' => ! $errors->has('password_confirmation'),
                    ])
                />
                @error('password_confirmation')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <button
                type="submit"
                class="mt-2 w-full cursor-pointer rounded-sm border border-zinc-300 bg-white px-4 py-3 text-sm font-semibold text-zinc-900 transition-colors hover:border-zinc-900 hover:bg-zinc-900 hover:text-white focus:outline-none focus:ring-2 focus:ring-zinc-900/20"
            >
                Đăng ký
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-zinc-700">
            Đã có tài khoản?
            <a href="{{ route('login') }}" class="font-semibold text-zinc-900 hover:underline">
                Đăng nhập
            </a>
        </p>
    </div>
</x-layouts.auth.split>
