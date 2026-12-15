<x-filament::section
    heading="Thanh toán và điều chỉnh"
    description="Mỗi đơn chỉ tính một giao dịch đã xác minh và tất toán. Các khoản hoàn tiền được ghi nhận trong điều chỉnh thủ công."
>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <caption class="sr-only">Số lượng và tổng số tiền theo loại nghiệp vụ</caption>
            <thead class="border-b border-gray-200 text-gray-600 dark:border-white/10 dark:text-gray-400">
                <tr>
                    <th scope="col" class="pb-3 text-start font-medium">Loại nghiệp vụ</th>
                    <th scope="col" class="px-2 pb-3 text-end font-medium">Số lượng</th>
                    <th scope="col" class="pb-3 text-end font-medium">Tổng số tiền</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 text-gray-950 dark:divide-white/10 dark:text-white">
                @foreach ($rows as $label => $row)
                    <tr>
                        <th scope="row" class="py-3 text-start font-medium">{{ $label }}</th>
                        <td class="px-2 py-3 text-end tabular-nums">{{ number_format($row['count'], 0, ',', '.') }}</td>
                        <td class="py-3 text-end font-semibold whitespace-nowrap tabular-nums">{{ $row['amount'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-slot name="footer">
        <x-filament::link :href="$revenueReportUrl" icon="heroicon-m-arrow-right" icon-position="after">
            Xem thống kê doanh thu
        </x-filament::link>
    </x-slot>
</x-filament::section>
