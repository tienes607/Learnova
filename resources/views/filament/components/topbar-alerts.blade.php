@php
    $totalAlerts = (int) ($counts['totalAlerts'] ?? 0);
    $pendingCourses = (int) ($counts['pendingCourses'] ?? 0);
    $pendingReports = (int) ($counts['pendingReports'] ?? 0);
    $pendingPayouts = (int) ($counts['pendingPayouts'] ?? 0);
@endphp

<x-filament::dropdown placement="bottom-end" teleport>
    <x-slot name="trigger">
        <x-filament::icon-button
            color="gray"
            icon="heroicon-o-bell"
            icon-size="lg"
            :badge="$totalAlerts > 0 ? $totalAlerts : null"
            badge-color="danger"
            label="Cảnh báo vận hành"
            tooltip="Cảnh báo vận hành"
        />
    </x-slot>

    <x-filament::dropdown.header icon="heroicon-o-bell-alert" :color="$totalAlerts > 0 ? 'warning' : 'gray'">
        Cảnh báo tồn đọng ({{ $totalAlerts }})
    </x-filament::dropdown.header>

    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item
            tag="a"
            :href="route('filament.admin.resources.courses.index', ['activeTab' => 'pending'])"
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
</x-filament::dropdown>
