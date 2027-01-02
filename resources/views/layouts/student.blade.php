@php
    $title = $title ?? 'Learnova';
    $activeNav = $activeNav ?? null;
    $resolvedUser = auth('web')->user();
    $canViewPurchaseHistory = $resolvedUser?->can('viewPurchaseHistory', \App\Models\Order::class);
    $displayName = filled($resolvedUser?->name) ? trim((string) $resolvedUser->name) : null;

    $initials = $displayName !== null
        ? collect(preg_split('/\s+/u', $displayName, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8'))
            ->pipe(function ($parts): string {
                if ($parts->isEmpty()) {
                    return 'HV';
                }

                if ($parts->count() === 1) {
                    return mb_substr($parts->first(), 0, 2, 'UTF-8');
                }

                return $parts->first().$parts->last();
            })
        : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="learnova">
    <head>
        @include('partials.head', ['title' => $title, 'learnova' => true])
    </head>
    <body class="flex min-h-screen flex-col bg-canvas font-body text-ink antialiased">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:inline-flex focus:min-h-11 focus:items-center focus:rounded-xl focus:bg-brand focus:px-4 focus:text-sm focus:font-semibold focus:text-white focus:outline-2 focus:outline-offset-2 focus:outline-brand"
        >
            Bỏ qua đến nội dung chính
        </a>

        <header class="sticky top-0 z-30 border-b border-line bg-surface">
            <div class="mx-auto flex h-[76px] w-full max-w-[1280px] items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-6">
                    <a
                        href="{{ route('home') }}"
                        class="inline-flex min-h-11 items-center gap-3 rounded-xl pr-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand">
                            <img
                                src="{{ asset('learnova-book-mark.svg') }}"
                                alt=""
                                aria-hidden="true"
                                class="h-4.5 w-auto"
                            >
                        </span>
                        <span class="font-heading text-lg font-bold tracking-tight text-ink">Learnova</span>
                    </a>

                    <nav aria-label="Điều hướng chính" class="hidden items-center gap-2 md:flex">
                        <a
                            href="{{ route('catalog.index') }}"
                            @if ($activeNav === 'catalog') aria-current="page" @endif
                            class="inline-flex min-h-11 items-center rounded-xl px-4 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $activeNav === 'catalog' ? 'bg-tint font-semibold text-brand' : 'font-medium text-ink hover:bg-canvas' }}"
                        >
                            Khám phá
                        </a>

                        @if ($resolvedUser !== null)
                            <a
                                href="{{ route('learning.index') }}"
                                @if ($activeNav === 'learning') aria-current="page" @endif
                                class="inline-flex min-h-11 items-center rounded-xl px-4 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $activeNav === 'learning' ? 'bg-tint font-semibold text-brand' : 'font-medium text-ink hover:bg-canvas' }}"
                            >
                                Khóa học của tôi
                            </a>

                            @if ($resolvedUser->role === 'instructor' && config('course-basic.enabled') === true)
                                <a
                                    href="{{ route('instructor.courses.index') }}"
                                    class="inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-medium text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                >
                                    Không gian giảng viên
                                </a>
                            @endif

                            @if ($canViewPurchaseHistory)
                                <a
                                    href="{{ route('orders.index') }}"
                                    @if ($activeNav === 'orders') aria-current="page" @endif
                                    class="inline-flex min-h-11 items-center rounded-xl px-4 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $activeNav === 'orders' ? 'bg-tint font-semibold text-brand' : 'font-medium text-ink hover:bg-canvas' }}"
                                >
                                    Lịch sử mua hàng
                                </a>
                            @endif
                        @endif
                    </nav>
                </div>

                {{-- Thanh tìm kiếm toàn cục trên desktop --}}
                <form
                    method="GET"
                    action="{{ route('catalog.index') }}"
                    role="search"
                    aria-label="Tìm khóa học"
                    class="relative hidden max-w-md flex-1 lg:block"
                >
                    <label for="header-course-search" class="sr-only">Tìm khóa học</label>
                    <svg
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <circle cx="10" cy="10" r="6" />
                        <path d="m15 15 6 6" />
                    </svg>
                    <input
                        id="header-course-search"
                        type="search"
                        name="q"
                        value="{{ request()->routeIs('catalog.index') ? request()->query('q') : '' }}"
                        maxlength="100"
                        placeholder="Tìm khóa học theo tiêu đề…"
                        class="block min-h-11 w-full rounded-xl border border-line bg-surface py-2 pr-4 pl-10 text-sm text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                    >
                </form>

                {{-- Khu vực tài khoản --}}
                <div class="hidden items-center gap-3 md:flex">
                    @if ($resolvedUser !== null)
                        <a href="{{ route('notifications.index') }}" aria-label="Thông báo" title="Thông báo"
                            class="inline-flex size-11 items-center justify-center rounded-xl hover:bg-tint focus-visible:outline-2 focus-visible:outline-brand">
                            <img src="{{ asset('learnova-notification-icon.svg') }}" alt="" class="h-4 w-auto">
                        </a>

                        <a
                            href="{{ route('profile.edit') }}"
                            title="{{ $displayName }}"
                            aria-label="Tài khoản {{ $displayName }}"
                            @if ($activeNav === 'profile') aria-current="page" @endif
                            class="inline-flex rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            <x-account.avatar :user="$resolvedUser" :initials="$initials" class="size-10 text-xs" />
                        </a>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="btn min-h-11 rounded-lg border border-line bg-surface px-4 text-xs font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                            >
                                Đăng xuất
                            </button>
                        </form>
                    @else
                        <a
                            href="{{ route('register') }}"
                            class="btn min-h-11 rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                        >
                            Đăng ký
                        </a>
                        <a
                            href="{{ route('login') }}"
                            class="btn btn-primary min-h-11 rounded-lg border-0 bg-brand px-5 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                        >
                            Đăng nhập
                        </a>
                    @endif
                </div>

                {{-- Nút menu mobile --}}
                <div class="flex items-center gap-2 md:hidden">
                    <a
                        href="{{ route('catalog.index') }}"
                        aria-label="Tìm kiếm khóa học"
                        class="inline-flex size-11 items-center justify-center rounded-xl text-ink hover:bg-canvas"
                    >
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="10" cy="10" r="6" />
                            <path d="m15 15 6 6" />
                        </svg>
                    </a>
                    <button
                        type="button"
                        data-student-menu-toggle
                        aria-controls="student-mobile-menu"
                        aria-expanded="false"
                        aria-label="Mở menu điều hướng"
                        class="inline-flex size-11 items-center justify-center rounded-xl border border-line bg-surface text-ink hover:bg-canvas"
                    >
                        <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                            <path d="M3 5.5H17M3 10H17M3 14.5H17" />
                        </svg>
                    </button>
                </div>
            </div>

            {{-- Menu thả xuống trên mobile --}}
            <div id="student-mobile-menu" data-student-menu-panel class="hidden border-t border-line bg-surface px-4 py-4 md:hidden">
                <nav aria-label="Điều hướng di động" class="flex flex-col gap-2">
                    <a
                        href="{{ route('home') }}"
                        class="flex min-h-11 items-center rounded-xl px-3 text-sm font-medium {{ $activeNav === 'home' ? 'bg-tint font-semibold text-brand' : 'text-ink hover:bg-canvas' }}"
                    >
                        Trang chủ
                    </a>
                    <a
                        href="{{ route('catalog.index') }}"
                        class="flex min-h-11 items-center rounded-xl px-3 text-sm font-medium {{ $activeNav === 'catalog' ? 'bg-tint font-semibold text-brand' : 'text-ink hover:bg-canvas' }}"
                    >
                        Khám phá khóa học
                    </a>

                    @if ($resolvedUser !== null)
                        @if ($canViewPurchaseHistory)
                            <a
                                href="{{ route('orders.index') }}"
                                @if ($activeNav === 'orders') aria-current="page" @endif
                                class="flex min-h-11 items-center rounded-xl px-3 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $activeNav === 'orders' ? 'bg-tint font-semibold text-brand' : 'font-medium text-ink hover:bg-canvas' }}"
                            >
                                Lịch sử mua hàng
                            </a>
                        @endif
                        <a
                            href="{{ route('learning.index') }}"
                            class="flex min-h-11 items-center rounded-xl px-3 text-sm font-medium {{ $activeNav === 'learning' ? 'bg-tint font-semibold text-brand' : 'text-ink hover:bg-canvas' }}"
                        >
                            Khóa học của tôi
                        </a>

                        @if ($resolvedUser->role === 'instructor' && config('course-basic.enabled') === true)
                            <a
                                href="{{ route('instructor.courses.index') }}"
                                class="flex min-h-11 items-center rounded-xl px-3 text-sm font-medium text-ink hover:bg-canvas"
                            >
                                Không gian giảng viên
                            </a>
                        @endif

                        <a href="{{ route('notifications.index') }}"
                            class="flex min-h-11 items-center rounded-xl px-3 text-sm font-medium {{ $activeNav === 'notifications' ? 'bg-tint font-semibold text-brand' : 'text-ink hover:bg-canvas' }}">
                            Thông báo
                        </a>
                        <a
                            href="{{ route('profile.edit') }}"
                            @if ($activeNav === 'profile') aria-current="page" @endif
                            class="flex min-h-11 items-center rounded-xl px-3 text-sm font-medium {{ $activeNav === 'profile' ? 'bg-tint font-semibold text-brand' : 'text-ink hover:bg-canvas' }}"
                        >
                            Cài đặt tài khoản
                        </a>

                        <div class="mt-2 flex items-center justify-between border-t border-line pt-3">
                            <span class="text-sm font-semibold text-ink">{{ $displayName }}</span>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-sm min-h-10 rounded-lg border border-line bg-surface px-4 text-xs font-semibold text-ink shadow-none">
                                    Đăng xuất
                                </button>
                            </form>
                        </div>
                    @else
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <a
                                href="{{ route('register') }}"
                                class="btn min-h-11 rounded-lg border border-line bg-surface text-sm font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                            >
                                Đăng ký
                            </a>
                            <a
                                href="{{ route('login') }}"
                                class="btn btn-primary min-h-11 rounded-lg border-0 bg-brand text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                            >
                                Đăng nhập
                            </a>
                        </div>
                    @endif
                </nav>
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="flex-1 focus:outline-none">
            @yield('content')
        </main>

        <footer class="bg-[#151C38] text-white">
            <div class="mx-auto flex w-full max-w-[1280px] flex-col gap-4 px-4 py-10 sm:px-6 lg:px-8">
                <p class="font-heading text-xl font-bold tracking-tight">Learnova</p>
                <p class="text-sm text-white/75">Học điều mới. Mở lối đi riêng.</p>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-white/65">
                    <a href="{{ route('home') }}" class="hover:text-white">Trang chủ</a>
                    <span aria-hidden="true">·</span>
                    <a href="{{ route('catalog.index') }}" class="hover:text-white">Khám phá khóa học</a>
                    <span aria-hidden="true">·</span>
                    <span>© {{ now()->year }} Learnova</span>
                </div>
            </div>
        </footer>

        <script>
            (() => {
                const toggle = document.querySelector('[data-student-menu-toggle]');
                const panel = document.querySelector('[data-student-menu-panel]');
                if (!toggle || !panel) return;
                toggle.addEventListener('click', () => {
                    const isOpen = panel.classList.toggle('hidden') === false;
                    toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                });
            })();
        </script>
    </body>
</html>
