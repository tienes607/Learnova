@php
    use Filament\Support\Facades\FilamentAsset;

    $legendItems = $this->getLegendItems();
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section :heading="$this->getHeading()" :description="$this->getDescription()">
        <div
            class="@container"
            @if ($pollingInterval = $this->getPollingInterval())
                wire:poll.{{ $pollingInterval }}="updateChartData"
            @endif
        >
            @if ($legendItems === [])
                <x-filament::empty-state
                    :contained="false"
                    :heading="$this->getEmptyStateHeading()"
                    :description="$this->getEmptyStateDescription()"
                    :icon="$this->getEmptyStateIcon()"
                    icon-color="gray"
                />
            @else
                <div class="grid min-w-0 items-center gap-5 @md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                    <div
                        class="relative mx-auto aspect-square w-full max-w-52"
                        x-load
                        x-load-src="{{ FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                        wire:ignore
                        x-data="chart({
                            cachedData: @js($this->getCachedData()),
                            options: { plugins: { legend: { display: false } } },
                            type: 'doughnut',
                        })"
                    >
                        <canvas x-ref="canvas" aria-hidden="true" style="width: 100%; height: 100%; max-height: 100%"></canvas>

                        <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                        <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                        <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                        <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                        <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                        <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                        <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
                    </div>

                    <ul role="list" class="grid min-w-0 gap-3 text-sm">
                        @foreach ($legendItems as $item)
                            <li class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-2">
                                <span aria-hidden="true" class="mt-1.5 size-2 rounded-full" style="background-color: {{ $item['color'] }}"></span>
                                <span class="wrap-anywhere font-medium text-gray-950 dark:text-white">{{ $item['label'] }}</span>
                                <span class="text-end whitespace-nowrap tabular-nums text-gray-600 dark:text-gray-400">
                                    {{ number_format($item['count'], 0, ',', '.') }} lượt ({{ number_format($item['percentage'], 1, ',', '.') }}%)
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
