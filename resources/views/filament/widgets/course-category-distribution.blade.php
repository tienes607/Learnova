<x-filament-widgets::widget>
    <x-filament::section heading="Số khóa học theo danh mục" description="Tính theo danh mục chính của khóa học.">
        <div wire:poll.{{ $this->getPollingInterval() }}>
            @if ($items === [])
                <x-filament::empty-state
                    :contained="false"
                    heading="Dữ liệu khóa học trống."
                    description="Chưa có khóa học để tổng hợp."
                    icon-color="gray"
                />
            @else
                <ul role="list" class="grid gap-4 text-sm">
                    @foreach ($items as $item)
                        <li wire:key="course-category-{{ $item['id'] }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2">
                            <span class="wrap-anywhere font-medium text-gray-950 dark:text-white">{{ $item['label'] }}</span>
                            <span class="text-end whitespace-nowrap tabular-nums text-gray-600 dark:text-gray-400">
                                {{ number_format($item['count'], 0, ',', '.') }} khóa ({{ number_format($item['percentage'], 1, ',', '.') }}%)
                            </span>
                            <div class="col-span-2 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" aria-hidden="true">
                                <div class="h-full rounded-full bg-primary-600 dark:bg-primary-400" style="width: {{ $item['percentage'] }}%"></div>
                            </div>
                            <details wire:ignore.self class="col-span-2">
                                <summary class="cursor-pointer text-primary-600 hover:underline focus-visible:underline dark:text-primary-400">
                                    Xem theo trạng thái<span class="sr-only"> của {{ $item['label'] }}</span>
                                </summary>
                                <dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-gray-600 dark:text-gray-400">
                                    @foreach ($item['statuses'] as $label => $count)
                                        <dt>{{ $label }}</dt>
                                        <dd class="text-end tabular-nums">{{ number_format($count, 0, ',', '.') }} khóa</dd>
                                    @endforeach
                                </dl>
                            </details>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
