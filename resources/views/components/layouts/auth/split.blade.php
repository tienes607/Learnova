@props(['title' => 'Learnova'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="learnova">
    <head>
        @include('partials.head', ['title' => $title, 'learnova' => true])
    </head>
    <body class="min-h-screen bg-canvas font-body text-ink antialiased">
        <div class="grid min-h-screen lg:grid-cols-2">
            {{-- Left Studio Panel --}}
            <aside class="relative hidden flex-col justify-between overflow-hidden border-r border-line bg-tint px-12 py-12 lg:flex xl:px-16">
                <a href="{{ route('home') }}" class="inline-flex w-fit items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand text-white shadow-sm">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                            <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                        </svg>
                    </span>
                    <span class="font-heading text-lg font-bold tracking-tight text-ink">Learnova</span>
                </a>

                <div class="my-auto max-w-lg py-12">
                    <h1 class="font-heading text-4xl leading-[1.18] font-bold tracking-tight text-ink xl:text-[44px]">
                        Tri thức của bạn.<br>
                        Khởi đầu của ai đó.
                    </h1>
                    <p class="mt-5 text-body-lg leading-relaxed text-muted">
                        Một không gian để sáng tạo, giảng dạy và đồng hành cùng những người ham học hỏi.
                    </p>
                </div>

                <p class="text-xs font-semibold tracking-[0.14em] text-brand uppercase">
                    LEARNOVA STUDIO
                </p>
            </aside>

            {{-- Right Form Panel --}}
            <main class="flex min-h-screen flex-col items-center justify-center bg-surface px-6 py-12 sm:px-12">
                <div class="w-full max-w-[440px]">
                    <a href="{{ route('home') }}" class="mb-8 inline-flex items-center gap-3 lg:hidden">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand text-white">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                            </svg>
                        </span>
                        <span class="font-heading text-lg font-bold tracking-tight text-ink">Learnova</span>
                    </a>

                    {{ $slot }}
                </div>
            </main>
        </div>

        @fluxScripts
    </body>
</html>
