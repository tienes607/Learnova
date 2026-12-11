@props(['title' => 'Learnova'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => $title])
    </head>
    <body class="min-h-screen bg-white text-zinc-900 antialiased">
        <div class="grid min-h-screen lg:grid-cols-2">
            {{-- Left Studio Panel --}}
            <aside class="hidden flex-col justify-between border-r border-zinc-200 bg-[#efefef] px-12 py-12 lg:flex xl:px-16">
                <a href="{{ route('home') }}" class="inline-flex w-fit items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-md bg-[#333333] text-white">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                            <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                        </svg>
                    </span>
                    <span class="text-lg font-semibold tracking-tight text-zinc-900">Learnova</span>
                </a>

                <div class="my-auto max-w-lg py-12">
                    <h1 class="text-4xl leading-[1.18] font-bold tracking-tight text-zinc-900 xl:text-[44px]">
                        Tri thức của bạn.<br>
                        Khởi đầu của ai đó.
                    </h1>
                    <p class="mt-5 text-base leading-relaxed text-zinc-600">
                        Một không gian để sáng tạo, giảng dạy và đồng hành cùng những người ham học hỏi.
                    </p>
                </div>

                <p class="text-xs font-medium tracking-[0.14em] text-zinc-500 uppercase">
                    LEARNOVA STUDIO
                </p>
            </aside>

            {{-- Right Form Panel --}}
            <main class="flex min-h-screen flex-col items-center justify-center bg-white px-6 py-12 sm:px-12">
                <div class="w-full max-w-[440px]">
                    <a href="{{ route('home') }}" class="mb-8 inline-flex items-center gap-3 lg:hidden">
                        <span class="flex h-10 w-10 items-center justify-center rounded-md bg-[#333333] text-white">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                            </svg>
                        </span>
                        <span class="text-lg font-semibold tracking-tight text-zinc-900">Learnova</span>
                    </a>

                    {{ $slot }}
                </div>
            </main>
        </div>

        @fluxScripts
    </body>
</html>
