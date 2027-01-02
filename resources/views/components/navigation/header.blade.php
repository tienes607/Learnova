@props([
    'breadcrumbs' => [],
    'user' => null,
    'sidebarId' => 'instructor-sidebar',
])

@php
    $resolvedUser = $user ?? auth()->user();
    $displayName = filled($resolvedUser?->name) ? trim((string) $resolvedUser->name) : 'Giảng viên';

    $initials = collect(preg_split('/\s+/u', $displayName, -1, PREG_SPLIT_NO_EMPTY))
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8'))
        ->pipe(function ($parts): string {
            if ($parts->isEmpty()) {
                return 'GV';
            }

            if ($parts->count() === 1) {
                return mb_substr($parts->first(), 0, 2, 'UTF-8');
            }

            return $parts->first().$parts->last();
        });
@endphp

<header {{ $attributes->class(['sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-line bg-surface px-4 sm:px-6 lg:px-10']) }}>
    <div class="flex min-w-0 items-center gap-3">
        <button
            type="button"
            data-sidebar-toggle
            aria-controls="{{ $sidebarId }}"
            aria-expanded="false"
            aria-label="Mở menu điều hướng"
            class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-line bg-surface text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand lg:hidden"
        >
            <svg class="size-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M3 5.5H17M3 10H17M3 14.5H17" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
            </svg>
        </button>

        <x-navigation.breadcrumbs :items="$breadcrumbs" compact />
    </div>

    <div class="flex shrink-0 items-center gap-3">
        @if (isset($actions) && $actions->isNotEmpty())
            <div class="flex items-center gap-2">
                {{ $actions }}
            </div>
        @endif

        <a
            href="{{ route('notifications.index') }}"
            aria-label="Thông báo"
            title="Thông báo"
            class="inline-flex size-11 items-center justify-center rounded-xl text-muted hover:bg-tint focus-visible:outline-2 focus-visible:outline-brand"
        >
            <img
                src="{{ asset('learnova-notification-icon.svg') }}"
                alt=""
                aria-hidden="true"
                class="h-4 w-auto"
            />
        </a>

        <a
            href="{{ route('instructor.profile.edit') }}"
            title="{{ $displayName }}"
            aria-label="Tài khoản {{ $displayName }}"
            class="inline-flex rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
            <x-account.avatar :user="$resolvedUser" :initials="$initials" class="size-10 text-sm" />
        </a>
    </div>
</header>
