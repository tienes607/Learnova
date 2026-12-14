@props([
    'activeNav' => null,
    'user' => null,
    'sidebarId' => 'instructor-sidebar',
])

@php
    $resolvedUser = $user ?? auth()->user();
    $displayName = filled($resolvedUser?->name) ? trim((string) $resolvedUser->name) : 'Giảng viên';
    $roleSubtitle = $resolvedUser?->email_verified_at
        ? 'Giảng viên · Đã xác thực'
        : 'Giảng viên';

    $hasHomeRoute = \Illuminate\Support\Facades\Route::has('home');
    $hasLogoutRoute = \Illuminate\Support\Facades\Route::has('logout');
    $hasProfileRoute = \Illuminate\Support\Facades\Route::has('instructor.profile.edit');
    $canViewFinances = $resolvedUser?->hasPermission('panel.instructor') && $resolvedUser->hasPermission('payouts.view-own');

    $navItems = [
        [
            'key' => 'dashboard',
            'label' => 'Tổng quan',
            'route' => 'instructor.dashboard',
            'pattern' => 'instructor.dashboard',
            'icon' => 'dashboard',
        ],
        [
            'key' => 'courses',
            'label' => 'Khóa học của tôi',
            'route' => 'instructor.courses.index',
            'pattern' => 'instructor.courses.*',
            'icon' => 'courses',
        ],
        [
            'key' => 'students',
            'label' => 'Học viên',
            'route' => 'instructor.students.index',
            'pattern' => 'instructor.students.*',
            'icon' => 'students',
        ],
        [
            'key' => 'reviews',
            'label' => 'Đánh giá',
            'route' => 'instructor.reviews.index',
            'pattern' => 'instructor.reviews.*',
            'icon' => 'reviews',
        ],
        [
            'key' => 'revenue',
            'label' => 'Báo cáo doanh thu',
            'route' => $canViewFinances ? 'filament.instructor.pages.instructor-cash-flow-history' : 'instructor.revenue.index',
            'pattern' => 'instructor.revenue.*',
            'icon' => 'revenue',
        ],
        [
            'key' => 'payouts',
            'label' => 'Số dư & chi trả',
            'route' => $canViewFinances ? 'filament.instructor.pages.instructor-revenue-overview' : 'instructor.payouts.index',
            'pattern' => 'instructor.payouts.*',
            'icon' => 'payouts',
        ],
    ];
@endphp

<aside
    id="{{ $sidebarId }}"
    aria-label="Điều hướng giảng viên"
    data-sidebar-panel
    class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-line bg-surface transition-transform duration-200 ease-out lg:sticky lg:top-0 lg:bottom-auto lg:z-auto lg:h-screen lg:shrink-0 lg:translate-x-0 lg:self-start"
>
    <div class="flex h-16 shrink-0 items-center justify-between gap-3 px-5">
        @if ($hasHomeRoute)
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
                    />
                </span>
                <span class="font-heading text-lg font-bold tracking-tight text-ink">Learnova</span>
            </a>
        @else
            <div class="inline-flex min-h-11 items-center gap-3">
                <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand">
                    <img
                        src="{{ asset('learnova-book-mark.svg') }}"
                        alt=""
                        aria-hidden="true"
                        class="h-4.5 w-auto"
                    />
                </span>
                <span class="font-heading text-lg font-bold tracking-tight text-ink">Learnova</span>
            </div>
        @endif

        <button
            type="button"
            data-sidebar-close
            aria-label="Đóng menu điều hướng"
            class="inline-flex size-11 items-center justify-center rounded-xl text-muted transition-colors hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand lg:hidden"
        >
            <svg class="size-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M5 5L15 15M15 5L5 15" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
            </svg>
        </button>
    </div>

    <div class="flex flex-1 flex-col overflow-y-auto px-4 pb-5">
        <div class="rounded-xl border border-line/70 bg-canvas px-3.5 py-3">
            <p class="font-heading text-xs font-bold tracking-wider text-ink uppercase">Learnova Studio</p>
            <p class="mt-0.5 text-xs text-muted">Không gian giảng viên</p>
        </div>

        <nav aria-label="Quản lý giảng dạy" class="mt-5 flex flex-col gap-1">
            <p class="px-3 pb-1.5 text-[11px] font-semibold tracking-wider text-muted uppercase">
                Quản lý giảng dạy
            </p>

            @foreach ($navItems as $item)
                @php
                    $isActive = $activeNav !== null
                        ? $activeNav === $item['key']
                        : request()->routeIs($item['pattern']);
                    $routeExists = \Illuminate\Support\Facades\Route::has($item['route']);
                @endphp

                @if ($routeExists)
                    <a
                        href="{{ route($item['route']) }}"
                        @if ($isActive) aria-current="page" @endif
                        class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $isActive ? 'bg-tint font-semibold text-brand' : 'text-muted hover:bg-canvas hover:text-ink' }}"
                    >
                        @switch($item['icon'])
                            @case('dashboard')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <rect x="2" y="2" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                    <rect x="10.5" y="2" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                    <rect x="2" y="10.5" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                    <rect x="10.5" y="10.5" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                </svg>
                                @break
                            @case('courses')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M9 14.5C11.2 13 14.1 13 16.25 13.75V3C14.75 2.25 11.8 1.5 9 3.75C6.2 1.5 3.25 2.25 1.75 3V13.75C3.9 13 6.8 13 9 14.5ZM9 3.75V14.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('students')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M12.5 15V13.75C12.5 12.37 11.38 11.25 10 11.25H4.5C3.12 11.25 2 12.37 2 13.75V15M15.75 15V13.75C15.75 12.6 14.96 11.63 13.9 11.34M11.65 3.1C12.71 3.39 13.5 4.35 13.5 5.5C13.5 6.65 12.71 7.61 11.65 7.9M9.75 5.5C9.75 6.88 8.63 8 7.25 8C5.87 8 4.75 6.88 4.75 5.5C4.75 4.12 5.87 3 7.25 3C8.63 3 9.75 4.12 9.75 5.5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('reviews')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M9 2.25L11.09 6.48L15.75 7.16L12.38 10.44L13.17 15.08L9 12.89L4.83 15.08L5.62 10.44L2.25 7.16L6.91 6.48L9 2.25Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('revenue')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M2.5 14.5H15.5M3.5 11.5L7 8L9.75 10.75L14.5 5.5M14.5 5.5H11.5M14.5 5.5V8.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('payouts')
                                <img src="{{ asset('learnova-payout-icon.svg') }}" alt="" aria-hidden="true" class="size-4.5 shrink-0" />
                                @break
                        @endswitch
                        <span class="truncate">{{ $item['label'] }}</span>
                    </a>
                @else
                    <span
                        aria-disabled="true"
                        @if ($isActive) aria-current="page" @endif
                        class="flex min-h-11 cursor-not-allowed items-center gap-3 rounded-xl px-3 text-sm font-medium select-none {{ $isActive ? 'bg-tint font-semibold text-brand' : 'text-muted/70' }}"
                    >
                        @switch($item['icon'])
                            @case('dashboard')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <rect x="2" y="2" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                    <rect x="10.5" y="2" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                    <rect x="2" y="10.5" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                    <rect x="10.5" y="10.5" width="5.5" height="5.5" rx="1.2" stroke="currentColor" stroke-width="1.5" />
                                </svg>
                                @break
                            @case('courses')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M9 14.5C11.2 13 14.1 13 16.25 13.75V3C14.75 2.25 11.8 1.5 9 3.75C6.2 1.5 3.25 2.25 1.75 3V13.75C3.9 13 6.8 13 9 14.5ZM9 3.75V14.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('students')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M12.5 15V13.75C12.5 12.37 11.38 11.25 10 11.25H4.5C3.12 11.25 2 12.37 2 13.75V15M15.75 15V13.75C15.75 12.6 14.96 11.63 13.9 11.34M11.65 3.1C12.71 3.39 13.5 4.35 13.5 5.5C13.5 6.65 12.71 7.61 11.65 7.9M9.75 5.5C9.75 6.88 8.63 8 7.25 8C5.87 8 4.75 6.88 4.75 5.5C4.75 4.12 5.87 3 7.25 3C8.63 3 9.75 4.12 9.75 5.5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('reviews')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M9 2.25L11.09 6.48L15.75 7.16L12.38 10.44L13.17 15.08L9 12.89L4.83 15.08L5.62 10.44L2.25 7.16L6.91 6.48L9 2.25Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('revenue')
                                <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                    <path d="M2.5 14.5H15.5M3.5 11.5L7 8L9.75 10.75L14.5 5.5M14.5 5.5H11.5M14.5 5.5V8.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                @break
                            @case('payouts')
                                <img src="{{ asset('learnova-payout-icon.svg') }}" alt="" aria-hidden="true" class="size-4.5 shrink-0 opacity-75" />
                                @break
                        @endswitch
                        <span class="truncate">{{ $item['label'] }}</span>
                    </span>
                @endif
            @endforeach
        </nav>

        <div class="mt-auto pt-6">
            @if ($hasProfileRoute)
                <a
                    href="{{ route('instructor.profile.edit') }}"
                    @if ($activeNav === 'profile' || request()->routeIs('instructor.profile.*')) aria-current="page" @endif
                    class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $activeNav === 'profile' || request()->routeIs('instructor.profile.*') ? 'bg-tint font-semibold text-brand' : 'text-ink hover:bg-canvas' }}"
                >
                    <svg class="size-4.5 shrink-0 text-muted" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                        <path d="M14.5 15.25V13.75C14.5 12.1 13.16 10.75 11.5 10.75H6.5C4.84 10.75 3.5 12.1 3.5 13.75V15.25M12 5.75C12 7.41 10.66 8.75 9 8.75C7.34 8.75 6 7.41 6 5.75C6 4.09 7.34 2.75 9 2.75C10.66 2.75 12 4.09 12 5.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span class="truncate">Cài đặt tài khoản</span>
                </a>
            @else
                <span
                    aria-disabled="true"
                    class="flex min-h-11 cursor-not-allowed items-center gap-3 rounded-xl px-3 text-sm font-medium text-muted/70 select-none"
                >
                    <svg class="size-4.5 shrink-0" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                        <path d="M14.5 15.25V13.75C14.5 12.1 13.16 10.75 11.5 10.75H6.5C4.84 10.75 3.5 12.1 3.5 13.75V15.25M12 5.75C12 7.41 10.66 8.75 9 8.75C7.34 8.75 6 7.41 6 5.75C6 4.09 7.34 2.75 9 2.75C10.66 2.75 12 4.09 12 5.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span class="truncate">Cài đặt tài khoản</span>
                </span>
            @endif

            <div class="mt-3 border-t border-line pt-4 px-3">
                <p class="truncate text-sm font-semibold text-ink">{{ $displayName }}</p>
                <p class="mt-0.5 text-xs text-muted">{{ $roleSubtitle }}</p>

                @if ($hasLogoutRoute)
                    <form method="POST" action="{{ route('logout') }}" class="mt-3">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-lg text-sm font-medium text-brand transition-colors hover:text-brand/80 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            <span>Đăng xuất</span>
                            <span aria-hidden="true">→</span>
                        </button>
                    </form>
                @else
                    <span
                        aria-disabled="true"
                        class="mt-3 inline-flex min-h-11 cursor-not-allowed items-center gap-1.5 text-sm font-medium text-muted/70 select-none"
                    >
                        <span>Đăng xuất</span>
                        <span aria-hidden="true">→</span>
                    </span>
                @endif
            </div>
        </div>
    </div>
</aside>
