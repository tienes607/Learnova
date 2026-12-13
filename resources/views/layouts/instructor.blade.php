@php
    $title = $title ?? 'Không gian giảng viên';
    $heading = $heading ?? null;
    $activeNav = $activeNav ?? null;
    $breadcrumbs = $breadcrumbs ?? [];
    $resolvedUser = ($user ?? null) ?? auth()->user();
    $resolvedBreadcrumbs = ! empty($breadcrumbs)
        ? $breadcrumbs
        : array_values(array_filter([
            ['label' => 'Không gian giảng viên'],
            filled($heading) ? ['label' => $heading] : null,
        ]));
    $sidebarId = 'instructor-sidebar';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="learnova">
    <head>
        @include('partials.head', ['title' => $title, 'learnova' => true])
    </head>
    <body class="min-h-screen bg-canvas font-body text-ink antialiased">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:inline-flex focus:min-h-11 focus:items-center focus:rounded-xl focus:bg-brand focus:px-4 focus:text-sm focus:font-semibold focus:text-white focus:outline-2 focus:outline-offset-2 focus:outline-brand"
        >
            Bỏ qua đến nội dung chính
        </a>

        <div class="flex min-h-screen w-full overflow-x-clip">
            <div
                data-sidebar-backdrop
                class="fixed inset-0 z-30 hidden bg-ink/40 lg:hidden"
                aria-hidden="true"
            ></div>

            <x-navigation.sidebar
                :active-nav="$activeNav"
                :user="$resolvedUser"
                :sidebar-id="$sidebarId"
            />

            <div class="flex min-w-0 flex-1 flex-col">
                <x-navigation.header
                    :breadcrumbs="$resolvedBreadcrumbs"
                    :user="$resolvedUser"
                    :sidebar-id="$sidebarId"
                >
                    @if (isset($headerActions))
                        <x-slot:actions>
                            {{ $headerActions }}
                        </x-slot:actions>
                    @endif
                </x-navigation.header>

                <main id="main-content" tabindex="-1" class="flex flex-1 flex-col px-4 py-6 focus:outline-none sm:px-6 lg:px-10 lg:py-8">
                    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col">
                        @if (filled($heading) || isset($pageActions) || View::hasSection('page-actions'))
                            <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
                                @if (filled($heading))
                                    <h1 class="font-heading text-heading-2 tracking-tight text-ink">
                                        {{ $heading }}
                                    </h1>
                                @endif

                                @if (isset($pageActions))
                                    <div class="flex flex-wrap items-center gap-3">
                                        {{ $pageActions }}
                                    </div>
                                @elseif (View::hasSection('page-actions'))
                                    <div class="flex flex-wrap items-center gap-3">
                                        @yield('page-actions')
                                    </div>
                                @endif
                            </div>
                        @endif

                        <div class="flex-1">
                            @isset($slot)
                                {{ $slot }}
                            @else
                                @yield('content')
                            @endisset
                        </div>

                        <x-navigation.footer />
                    </div>
                </main>
            </div>
        </div>

        <script>
            (() => {
                const sidebar = document.querySelector('[data-sidebar-panel]');
                const backdrop = document.querySelector('[data-sidebar-backdrop]');
                const toggleButton = document.querySelector('[data-sidebar-toggle]');
                const closeButton = document.querySelector('[data-sidebar-close]');

                if (!sidebar || !backdrop || !toggleButton) {
                    return;
                }

                const setOpen = (isOpen) => {
                    sidebar.classList.toggle('-translate-x-full', !isOpen);
                    sidebar.classList.toggle('translate-x-0', isOpen);
                    backdrop.classList.toggle('hidden', !isOpen);
                    toggleButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

                    if (isOpen && closeButton) {
                        closeButton.focus();
                    }
                };

                toggleButton.addEventListener('click', () => {
                    const expanded = toggleButton.getAttribute('aria-expanded') === 'true';
                    setOpen(!expanded);
                });

                closeButton?.addEventListener('click', () => {
                    setOpen(false);
                    toggleButton.focus();
                });

                backdrop.addEventListener('click', () => {
                    setOpen(false);
                    toggleButton.focus();
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && toggleButton.getAttribute('aria-expanded') === 'true') {
                        setOpen(false);
                        toggleButton.focus();
                    }
                });
            })();
        </script>
    </body>
</html>
