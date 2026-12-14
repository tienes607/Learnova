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

            @if ($unreadCount > 0)
                <x-filament::badge size="sm" color="notification">
                    {{ $unreadCount }}
                </x-filament::badge>
            @endif
        </button>
    </x-slot>

    <x-slot name="heading">
        <span class="inline-flex items-center gap-2">
            Thông báo
            @if ($unreadCount > 0)
                <x-filament::badge size="sm" color="notification">
                    {{ $unreadCount }}<span class="sr-only"> thông báo chưa đọc</span>
                </x-filament::badge>
            @endif
        </span>
    </x-slot>

    <livewire:admin-alert-list lazy />
</x-filament::modal>
