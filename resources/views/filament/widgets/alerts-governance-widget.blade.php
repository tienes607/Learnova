<x-filament-widgets::widget>
    <x-filament::section
        id="alerts-governance"
        heading="Cảnh báo vận hành & Nhật ký bảo mật"
        description="Tổng hợp yêu cầu chờ duyệt, báo cáo vi phạm, lệnh chi trả và sự kiện kiểm toán gần đây"
        icon="heroicon-o-shield-exclamation"
        icon-color="warning"
        collapsible
    >
        @if (isset($loadError))
            <p role="alert">Không thể tải dữ liệu. {{ $loadError }}</p>
            <x-filament::link tag="button" wire:click="$refresh">Tải lại</x-filament::link>
        @elseif ($alerts !== [])
            <div class="grid grid-cols-1 gap-3">
                @foreach ($alerts as $alert)
                    @php
                        $badgeColor = match ($alert['variant']) {
                            'danger' => 'danger',
                            'info' => 'info',
                            default => 'gray',
                        };
                    @endphp
                    <a href="{{ $alert['url'] }}" wire:navigate.hover class="admin-alert-card flex items-start justify-between gap-4 rounded-xl p-4">
                        <div class="min-w-0 space-y-1">
                            <div class="flex items-center gap-2">
                                <x-filament::badge :color="$badgeColor" size="sm">
                                    {{ $alert['code'] }}
                                </x-filament::badge>
                                <span class="truncate text-sm font-semibold text-gray-950 dark:text-white">
                                    {{ $alert['title'] }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $alert['description'] }}</p>
                        </div>

                        <x-filament::link tag="span" size="sm" class="shrink-0">
                            {{ $alert['actionLabel'] }}
                        </x-filament::link>
                    </a>
                @endforeach
            </div>
        @else
            <div class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5 text-success-500" />
                <span>Hệ thống đang vận hành ổn định, không có cảnh báo tồn đọng.</span>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
