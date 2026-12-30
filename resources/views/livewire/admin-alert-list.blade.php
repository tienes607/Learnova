<?php

use App\Filament\Pages\VnpayPayments;
use App\Services\AdminDashboardNavigationMetrics;
use Livewire\Volt\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination, WithoutUrlPagination;

    public function boot(): void
    {
        abort_unless(auth()->user()?->canAccessPanel(filament()->getPanel('admin')), 403);
    }

    public function placeholder(): string
    {
        return '<div role="status" class="px-6 py-4">Đang tải thông báo…</div>';
    }

    public function with(AdminDashboardNavigationMetrics $notifications): array
    {
        $userId = auth()->id();

        return [
            'groups' => $notifications->paginateGroups($userId),
            'unreadCounts' => $notifications->unreadCounts($userId),
        ];
    }

    public function markRead(string $kind, int $id, AdminDashboardNavigationMetrics $notifications): void
    {
        $notifications->markRead(auth()->id(), $kind, $id);
        $this->dispatch('refresh-sidebar');
    }

    public function markAllRead(AdminDashboardNavigationMetrics $notifications): void
    {
        $notifications->markAllRead(auth()->id());
        $this->dispatch('refresh-sidebar');
    }
}; ?>

<div class="space-y-3 p-3">
    @if (array_sum($unreadCounts) > 0)
        <div class="flex justify-end">
            <x-filament::button size="sm" color="gray" icon="heroicon-o-check" wire:click="markAllRead">
                Đánh dấu tất cả là đã đọc
            </x-filament::button>
        </div>
    @endif
    @forelse ($groups as $kind => $group)
        @php
            [$heading, $icon, $routeName] = match ($kind) {
                'course' => ['Khóa học chờ duyệt', 'heroicon-o-book-open', 'filament.admin.resources.courses.view'],
                'report' => ['Báo cáo đánh giá', 'heroicon-o-flag', 'filament.admin.resources.review-reports.view'],
                'payout' => ['Yêu cầu chi trả', 'heroicon-o-banknotes', 'filament.admin.resources.revenue.payouts.view'],
                'payment' => ['VNPAY cần đối soát', 'heroicon-o-credit-card', null],
                'payment_wait' => ['VNPAY chờ quá 24 giờ', 'heroicon-o-clock', null],
            };
        @endphp
        <details
            wire:key="alerts-group-{{ $kind }}"
            wire:ignore.self
            x-data="{ expanded: $persist(false).as('learnova.admin.{{ auth()->id() }}.alerts.{{ $kind }}') }"
            x-bind:open="expanded"
            x-on:toggle.self="expanded = $el.open"
            class="group overflow-hidden rounded-xl border border-gray-200 dark:border-white/10"
        >
            <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-600 dark:bg-white/5 dark:text-white dark:hover:bg-white/10 [&::-webkit-details-marker]:hidden">
                <x-filament::icon :icon="$icon" class="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
                <span>{{ $heading }}</span>
                @if ($unreadCounts[$kind] > 0)
                    <x-filament::badge size="sm" color="notification">{{ $unreadCounts[$kind] }}<span class="sr-only"> thông báo chưa đọc</span></x-filament::badge>
                @endif
                <x-filament::icon icon="heroicon-m-chevron-down" class="ms-auto size-4 shrink-0 text-gray-500 group-open:rotate-180 dark:text-gray-400" />
            </summary>
            <x-filament::dropdown.list>
                @foreach ($group as $alert)
                    @php
                        $sentAt = \Carbon\CarbonImmutable::parse($alert->occurred_at, 'UTC')->setTimezone('Asia/Ho_Chi_Minh');
                        $url = $routeName === null
                            ? VnpayPayments::getUrl(['transaction' => $alert->record_id])
                            : route($routeName, $alert->record_id);
                    @endphp
                    <div class="admin-alert-row" wire:key="alert-{{ $kind }}-{{ $alert->id }}">
                        <x-filament::dropdown.list.item tag="a" :href="$url">
                            @switch($kind)
                                @case('course')
                                    <strong class="block">{{ $alert->subject }}</strong>
                                    <span>{{ $alert->detail }} đã gửi khóa học để duyệt xuất bản.</span>
                                    @break
                                @case('report')
                                    <strong class="block">{{ $alert->subject }}</strong>
                                    <span>{{ $alert->detail }}</span>
                                    @break
                                @case('payout')
                                    <strong class="block">Chi trả {{ number_format((float) $alert->amount, 0, ',', '.') }} ₫ cho {{ $alert->detail }}</strong>
                                    <span>Lệnh {{ $alert->subject }} {{ $alert->status === 'requested' ? 'đang chờ xử lý.' : 'cần đối soát. Không chuyển tiền lần nữa.' }}</span>
                                    @break
                                @case('payment')
                                @case('payment_wait')
                                    <strong class="block">Đơn {{ $alert->subject }} · {{ \App\Models\Course::formatVnd($alert->amount) }}</strong>
                                    <span>{{ $kind === 'payment' ? 'Đối chiếu kết quả thanh toán và quyền học.' : 'Chưa có kết quả cuối cùng. Kiểm tra lại với VNPAY.' }}</span>
                                    @break
                            @endswitch
                            <time datetime="{{ $sentAt->toIso8601String() }}" class="mt-1 block text-xs font-normal text-gray-500 tabular-nums dark:text-gray-400">
                                {{ $routeName === null ? 'Giao dịch tạo lúc' : 'Gửi lúc' }} {{ $sentAt->format('H:i · d/m/Y') }}
                            </time>
                        </x-filament::dropdown.list.item>
                        <div class="flex justify-end px-4 pb-2">
                            @if ($alert->read_at === null)
                                <x-filament::button size="xs" color="gray" outlined wire:click="markRead('{{ $kind }}', {{ $alert->id }})">
                                    Đánh dấu đã đọc
                                </x-filament::button>
                            @else
                                <span class="text-xs text-gray-500 dark:text-gray-400">Đã đọc</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </x-filament::dropdown.list>
            @if ($group->hasPages())
                <nav aria-label="Phân trang {{ $heading }}" class="flex items-center justify-between gap-2 px-4 py-3">
                    <x-filament::button size="sm" color="gray" wire:click="previousPage('{{ $group->getPageName() }}')" :disabled="$group->onFirstPage()">Trang trước</x-filament::button>
                    <span class="text-xs text-gray-500 tabular-nums dark:text-gray-400">{{ $group->currentPage() }} / {{ $group->lastPage() }}</span>
                    <x-filament::button size="sm" color="gray" wire:click="nextPage('{{ $group->getPageName() }}')" :disabled="! $group->hasMorePages()">Trang sau</x-filament::button>
                </nav>
            @endif
        </details>
    @empty
        <p class="px-6 py-4 text-sm">Không có thông báo nào cần xử lý.</p>
    @endforelse
</div>
