<x-filament-panels::page>
    {{-- FR-67: Header tổng quan vận hành --}}
    <div class="mb-6">
        <div class="flex flex-col gap-1">
            <div class="flex items-center gap-2 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                <span>Báo cáo & Phân tích</span>
                <span>/</span>
                <span>Tổng quan hệ thống Dashboard</span>
            </div>

            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400 max-w-2xl">
                        Báo cáo tổng hợp số liệu vận hành đào tạo, doanh thu học phí, kiểm soát chất lượng giảng dạy và cảnh báo rủi ro toàn hệ thống.
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-shrink-0">
                    {{-- FR-67: Nút xuất báo cáo tổng hợp (theo Figma mockup) --}}
                    <a
                        href="{{ route('filament.admin.pages.admin-dashboard') }}"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition"
                    >
                        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="w-3.5 h-3.5" />
                        Xuất báo cáo tổng hợp (PDF/Excel)
                    </a>

                    {{-- FR-67: Tạo thông báo toàn sàn --}}
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-medium text-white shadow-sm hover:bg-primary-500 transition"
                    >
                        <x-filament::icon icon="heroicon-o-megaphone" class="w-3.5 h-3.5" />
                        + Tạo thông báo toàn sàn
                    </button>
                </div>
            </div>
        </div>

        {{-- FR-67 MS01: Trạng thái đồng bộ dữ liệu --}}
        <div class="mt-3 flex items-center gap-2 text-xs text-gray-400 dark:text-gray-500">
            <span class="inline-flex items-center gap-1">
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
                </span>
                HỆ THỐNG VẬN HÀNH [TRỰC TUYẾN]
            </span>
            <span>·</span>
            <span>Đang tải dữ liệu tổng quan...</span>
            <span>·</span>
            <span>FR-67 MS01 · Tự động làm mới khi tải trang</span>
        </div>
    </div>

    {{-- Widgets: FR-67 — hiển thị các khối thông tin trên Dashboard --}}
    @foreach ($this->getWidgets() as $widget)
        @livewire($widget)
    @endforeach
</x-filament-panels::page>
