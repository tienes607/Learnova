@props(['code', 'title', 'message'])

<!DOCTYPE html>
<html lang="vi" data-theme="learnova">
    <head>
        @include('partials.head', ['title' => $title, 'learnova' => true])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-canvas px-4 py-12 font-body text-ink antialiased">
        <main class="w-full max-w-xl rounded-panel border border-line bg-surface p-6 text-center sm:p-10">
            <p class="font-heading text-sm font-bold tracking-wider text-brand">LỖI {{ $code }}</p>
            <h1 class="mt-3 font-heading text-heading-3 sm:text-heading-2">{{ $title }}</h1>
            <p class="mt-3 text-sm leading-6 wrap-anywhere text-muted">{{ $message }}</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                {{ $slot }}
                <a href="{{ url('/') }}" class="learnova-primary">Về trang chủ</a>
            </div>
        </main>
    </body>
</html>
