@if ($report['total_reviews'] === 0)
    <x-filament::empty-state
        :heading="$hasFilters ? 'Chưa có đánh giá phù hợp với bộ lọc.' : 'Chưa có dữ liệu đánh giá.'"
        icon="heroicon-o-star"
        icon-color="gray"
    />
@else
    <x-filament::section heading="Phân bổ theo số sao">
        <ul role="list" class="grid gap-4">
            @foreach ($report['rating_counts'] as $rating => $reviewCount)
                @php($ratingShare = $reviewCount / $report['total_reviews'] * 100)

                <li class="grid grid-cols-2 items-center gap-x-4 gap-y-2 sm:grid-cols-[4rem_minmax(0,1fr)_10rem]">
                    <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $rating }} sao</span>

                    <div class="order-last col-span-2 h-2 overflow-hidden rounded-full bg-gray-100 sm:order-none sm:col-span-1 dark:bg-white/10" aria-hidden="true">
                        <div class="h-full rounded-full bg-primary-500" style="width: {{ $ratingShare }}%"></div>
                    </div>

                    <span class="text-right text-sm text-gray-600 tabular-nums dark:text-gray-400">
                        {{ number_format($reviewCount, 0, ',', '.') }} lượt ({{ number_format($ratingShare, 1, ',', '.') }}%)
                    </span>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
@endif
