<x-filament-panels::page>
    @if ($sales)
        <x-filament::section>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Thanh toán đã xác minh · 7 ngày trọn vẹn gần nhất · {{ $environment }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $sales['current'] }}</p>
                    <p class="text-sm">7 ngày trước đó · {{ $sales['previous'] }}</p>
                </div>
                @if ($sales['alert'])
                    <x-filament::badge color="warning">Biến động từ 50% so với kỳ trước</x-filament::badge>
                @endif
                <x-filament::link :href="\App\Filament\Pages\RevenueStats::getUrl()">Xem báo cáo doanh thu</x-filament::link>
            </div>
        </x-filament::section>
    @endif

    @if ($tabs)
        <nav class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Các nhóm cần theo dõi">
            @foreach ($tabs as $type => $item)
                <a href="{{ $item['url'] }}" aria-current="{{ $key === $type ? 'page' : 'false' }}"
                    @class([
                        'rounded-xl px-4 py-3 text-sm shadow-xs ring-1 transition hover:ring-primary-500',
                        'bg-primary-50 text-primary-800 ring-primary-500 dark:bg-primary-500/10 dark:text-primary-300' => $key === $type,
                        'bg-white text-gray-700 ring-gray-950/10 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/10' => $key !== $type,
                    ])>
                    <span class="flex items-center justify-between gap-2 font-medium">
                        {{ $item['label'] }}
                        <span class="text-xl font-semibold tabular-nums">{{ number_format($item['count'], 0, ',', '.') }}</span>
                    </span>
                    @if ($item['overdue'] !== null)
                        <span>{{ $item['overdue'] }} mục chờ từ {{ $hours }} giờ</span>
                    @endif
                </a>
            @endforeach
        </nav>
        <x-filament::section>
            <x-slot name="heading">{{ $tabs[$key]['label'] }}</x-slot>
            <div class="space-y-4 text-sm">
                @if ($tabs[$key]['overdue'] !== null)
                    <div class="flex flex-wrap items-center gap-3">
                        <span>Ngưỡng theo dõi</span>
                        @foreach ([12, 24, 48, 72] as $limit)
                            <x-filament::link :color="$limit === $hours ? 'primary' : 'gray'"
                                :href="$this::getUrl(['queue' => $key, 'hours' => $limit, 'late' => $late])">{{ $limit }} giờ</x-filament::link>
                        @endforeach
                        <x-filament::link :href="$this::getUrl(['queue' => $key, 'hours' => $hours, 'late' => ! $late])">
                            {{ $late ? 'Hiện tất cả' : 'Chỉ xem quá hạn' }}
                        </x-filament::link>
                    </div>
                @elseif ($key === 'quality')
                    <p>Điểm trung bình 30 ngày giảm từ 1 sao so với 30 ngày trước, có ít nhất 3 báo cáo chờ xử lý hoặc dưới 30% hoàn thành trong nhóm từ 5 học viên đã bắt đầu ít nhất 30 ngày và còn quyền học.</p>
                @elseif ($key === 'failures')
                    <p>Cùng một đơn có ít nhất 3 lần thanh toán thất bại liên tiếp trong giờ qua.</p>
                @else
                    <x-filament::link :href="\App\Filament\Pages\ReconciliationCenter::getUrl(['group' => 'duplicate'])">Mở trung tâm đối soát</x-filament::link>
                @endif
                <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse ($rows as $row)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div>
                                <x-filament::link :href="$row['url']">{{ $row['title'] }}</x-filament::link>
                                <p class="text-gray-500 dark:text-gray-400">{{ $row['detail'] }}</p>
                            </div>
                            <x-filament::badge :color="$row['warning'] ? 'warning' : 'gray'">{{ $row['badge'] }}</x-filament::badge>
                        </li>
                    @empty
                        <li class="py-3 text-gray-500 dark:text-gray-400">Không có mục nào cần xử lý trong nhóm này.</li>
                    @endforelse
                </ul>
                @if ($rows->hasPages())
                    <div class="flex items-center justify-between gap-3">
                        @if ($rows->previousPageUrl())
                            <x-filament::link :href="$rows->previousPageUrl()">Trang trước</x-filament::link>
                        @endif
                        <span>Trang {{ $rows->currentPage() }}</span>
                        @if ($rows->nextPageUrl())
                            <x-filament::link :href="$rows->nextPageUrl()">Trang sau</x-filament::link>
                        @endif
                    </div>
                @endif
            </div>
        </x-filament::section>
    @else
        <p>Không có nhóm xử lý nào thuộc quyền truy cập của bạn.</p>
    @endif
</x-filament-panels::page>
