@php
    $totalAlerts = (int) ($counts['totalAlerts'] ?? 0);
    $pendingCourses = (int) ($counts['pendingCourses'] ?? 0);
    $pendingReports = (int) ($counts['pendingReports'] ?? 0);
    $pendingPayouts = (int) ($counts['pendingPayouts'] ?? 0);
@endphp

<x-filament::modal
    id="admin-alerts-modal"
    class="admin-alerts-modal"
    slide-over
    sticky-header
    teleport="body"
    width="md"
>
    <x-slot name="trigger">
        <button
            type="button"
            aria-label="Thông báo vận hành"
            aria-haspopup="dialog"
            aria-controls="admin-alerts-modal"
            class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-sm font-medium text-gray-700 transition hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:text-gray-200 dark:hover:bg-white/5"
        >
            <x-filament::icon icon="heroicon-o-bell" class="size-5 shrink-0 text-gray-500 dark:text-gray-400" />

            <span x-show="$store.sidebar.isOpen" class="min-w-0 flex-1 truncate">Thông báo</span>

            @if ($totalAlerts > 0)
                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:bg-rose-400/15 dark:text-rose-300">
                    {{ $totalAlerts }}
                </span>
            @endif
        </button>
    </x-slot>

    <x-slot name="heading">
        <span class="inline-flex items-center gap-2">
            Thông báo
            <x-filament::badge size="sm" :color="$totalAlerts > 0 ? 'warning' : 'gray'">
                {{ $totalAlerts }}<span class="sr-only"> cảnh báo tồn đọng</span>
            </x-filament::badge>
        </span>
    </x-slot>

    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item
            tag="a"
            :href="route('filament.admin.resources.courses.index', ['tab' => 'pending'])"
            icon="heroicon-o-book-open"
            :badge="$pendingCourses"
            :badge-color="$pendingCourses > 0 ? 'warning' : 'gray'"
        >
            Khóa học chờ duyệt
        </x-filament::dropdown.list.item>

        <x-filament::dropdown.list.item
            tag="a"
            :href="route('filament.admin.resources.review-reports.index')"
            icon="heroicon-o-flag"
            :badge="$pendingReports"
            :badge-color="$pendingReports > 0 ? 'danger' : 'gray'"
        >
            Báo cáo review vi phạm
        </x-filament::dropdown.list.item>

        <x-filament::dropdown.list.item
            tag="a"
            :href="route('filament.admin.resources.revenue.payouts.index')"
            icon="heroicon-o-banknotes"
            :badge="$pendingPayouts"
            :badge-color="$pendingPayouts > 0 ? 'info' : 'gray'"
        >
            Yêu cầu chi trả chờ xử lý
        </x-filament::dropdown.list.item>
    </x-filament::dropdown.list>
</x-filament::modal>
