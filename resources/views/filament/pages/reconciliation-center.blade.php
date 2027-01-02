<x-filament-panels::page>
    <div wire:poll.60s.visible class="flex flex-wrap items-center gap-3 text-sm">
        <x-filament::badge :color="$monitor['issue'] ? 'warning' : 'success'">
            {{ $monitor['issue'] ?? 'Đối soát tự động đang chạy' }}
        </x-filament::badge>
        <span class="text-gray-600 dark:text-gray-400">{{ $monitor['description'] }}</span>
    </div>
    <nav aria-label="Nhóm đối soát" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-950 dark:text-white">Cần theo dõi</h2>
            <x-filament::badge color="gray">Môi trường {{ $environment }}</x-filament::badge>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            @foreach (collect($groups)->except(['resolved', 'payout_history']) as $key => $item)
                <a href="{{ $item['url'] }}" aria-current="{{ $this->group === $key ? 'page' : 'false' }}"
                    @class([
                        'flex items-center justify-between gap-2 rounded-xl px-4 py-3 text-sm font-medium shadow-xs ring-1 transition hover:ring-primary-500',
                        'bg-primary-50 text-primary-800 ring-primary-500 dark:bg-primary-500/10 dark:text-primary-300' => $this->group === $key,
                        'bg-white text-gray-700 ring-gray-950/10 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/10' => $this->group !== $key,
                    ])>
                    {{ $item['label'] }}
                    <span class="text-xl font-semibold tabular-nums">{{ number_format($item['count'], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
            <span class="text-gray-500 dark:text-gray-400">Lịch sử</span>
            @foreach (collect($groups)->only(['resolved', 'payout_history']) as $key => $item)
                <a href="{{ $item['url'] }}" aria-current="{{ $this->group === $key ? 'page' : 'false' }}"
                    class="font-medium text-primary-700 underline-offset-4 hover:underline aria-[current=page]:underline dark:text-primary-400">
                    {{ $item['label'] }} ({{ number_format($item['count'], 0, ',', '.') }})
                </a>
            @endforeach
        </div>
    </nav>

    <div class="space-y-3">
        <h2 class="font-semibold text-gray-950 dark:text-white">{{ $groups[$this->group]['label'] }}</h2>
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $description }}</p>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
