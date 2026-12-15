<x-layouts.auth.split title="Quên mật khẩu - Learnova">
    <div>
        <p class="text-sm font-semibold tracking-[0.16em] text-brand uppercase">Learnova Studio</p>
        <h2 class="mt-3 font-heading text-heading-2 tracking-tight text-ink">
            Quên mật khẩu?
        </h2>
        <p class="mt-2 text-body text-muted">
            Nhập email để nhận liên kết đặt lại mật khẩu.
        </p>

        @if (session('status'))
            <p role="status" class="mt-5 rounded-xl border border-success/20 bg-success-bg px-4 py-3 text-sm font-medium text-success">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}" novalidate class="mt-6 space-y-5">
            @csrf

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
                Gửi liên kết đặt lại
            </button>
        </form>
    </div>
</x-layouts.auth.split>
