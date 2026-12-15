<x-layouts.auth.split title="Quên mật khẩu - Learnova">
    <div>
        <h2 class="text-2xl font-bold tracking-tight text-zinc-900">
            Quên mật khẩu?
        </h2>
        <p class="mt-2 text-sm text-zinc-600">
            Nhập email để nhận liên kết đặt lại mật khẩu.
        </p>

        @if (session('status'))
            <p role="status" class="mt-5 text-sm font-medium text-emerald-900">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}" novalidate class="mt-6 space-y-5">
            @csrf

            <div>
                <label for="email" class="block text-sm font-semibold text-zinc-800">
                    Email đăng ký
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
                Gửi liên kết đặt lại
            </button>
        </form>
    </div>
</x-layouts.auth.split>
