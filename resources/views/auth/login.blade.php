<!DOCTYPE html>
<html lang="vi" data-theme="learnova">
    <head>
        @include('partials.head', ['title' => 'Đăng nhập', 'learnova' => true])
    </head>
    <body class="bg-surface font-body text-ink antialiased">
        <main class="grid min-h-dvh lg:grid-cols-2">
            <section aria-label="Learnova Studio" class="flex flex-col justify-between gap-10 bg-[#151b35] px-6 py-8 text-white sm:px-12 lg:px-16 lg:py-16">
                <a href="{{ route('home') }}" class="inline-flex w-fit items-center gap-3 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-brand"><img src="{{ asset('learnova-book-mark.svg') }}" alt="" class="h-5 w-5"></span>
                    <span class="font-heading text-lg font-bold">Learnova</span>
                </a>
                <div class="max-w-xl py-4 lg:py-20">
                    <p class="font-heading text-3xl leading-tight font-bold sm:text-4xl xl:text-display">Tri thức của bạn.<br>Khởi đầu của ai đó.</p>
                    <p class="mt-6 max-w-lg text-base leading-7 text-white/90 sm:text-lg">Một không gian để sáng tạo, giảng dạy và đồng hành cùng những người ham học hỏi.</p>
                </div>
                <p class="hidden text-xs tracking-wider uppercase lg:block">Learnova Studio</p>
            </section>
            <section aria-labelledby="login-heading" class="flex items-center justify-center px-6 py-12 sm:px-12 lg:py-20">
                <div class="w-full max-w-[460px]">
                    <h1 id="login-heading" class="font-heading text-heading-2 font-bold">Chào mừng trở lại</h1>
                    <p class="mt-5 text-sm leading-6 text-muted">Đăng nhập để tiếp tục hành trình truyền cảm hứng.</p>
                    @if (isset($throttleMessage))
                        <p role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $throttleMessage }}</p>
                    @endif
                    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
                        @csrf
                        <x-form-field name="email" label="Email" required>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus maxlength="255" placeholder="ban@example.com" class="learnova-control" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @error('email') aria-describedby="email-error" @enderror>
                        </x-form-field>
                        <x-form-field name="password" label="Mật khẩu" required>
                            <input id="password" name="password" type="password" autocomplete="current-password" required class="learnova-control" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" @error('password') aria-describedby="password-error" @enderror>
                        </x-form-field>
                        <button type="submit" class="learnova-primary w-full">Đăng nhập</button>
                    </form>
                </div>
            </section>
        </main>
    </body>
</html>
