<div aria-live="polite" class="text-sm">
    @isset($message)
        <p class="text-gray-600 dark:text-gray-300">{{ $message }}</p>
    @else
        @php
            $money = app(\App\Services\InstructorRevenueSummary::class);
            $labels = [
                'amount' => 'Thanh toán',
                'basis' => 'Căn cứ chia',
                'instructor' => 'Giảng viên nhận',
                'platform' => 'Nền tảng sau phí',
                'fee' => 'Phí cổng',
            ];
            $colors = ['instructor' => '#0d9488', 'platform' => '#6366f1', 'fee' => '#d97706'];
        @endphp
        <div class="grid items-center gap-6 lg:grid-cols-[10rem_1fr]">
            @if ($proposed['platform'] < 0)
                <p class="font-medium text-danger-600 dark:text-danger-400" role="alert">
                    Phần của nền tảng không đủ bù phí cổng. Khoản thiếu là {{ $money->formatAmount(substr($proposed['platform'], 1)) }}.
                </p>
            @else
                @php
                    $instructorEnd = round($proposed['instructor'] / $proposed['amount'] * 100, 5);
                    $platformEnd = round(100 - $proposed['fee'] / $proposed['amount'] * 100, 5);
                @endphp
                <div class="mx-auto flex size-36 items-center justify-center rounded-full" aria-hidden="true"
                     style="background: conic-gradient(#0d9488 0 {{ $instructorEnd }}%, #6366f1 {{ $instructorEnd }}% {{ $platformEnd }}%, #d97706 {{ $platformEnd }}% 100%)">
                    <div class="flex size-24 items-center justify-center rounded-full bg-white text-xs font-medium dark:bg-gray-900">Đang soạn</div>
                </div>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-left tabular-nums">
                    <thead class="text-xs text-gray-500 dark:text-gray-400">
                        <tr>
                            <th class="pb-2 font-medium">Khoản mục</th>
                            @if ($current)
                                <th class="pb-2 text-right font-medium">Hiện tại · v{{ $version }}</th>
                            @endif
                            <th class="pb-2 text-right font-medium">Đang soạn</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($labels as $key => $label)
                            <tr>
                                <th class="py-2 pr-3 font-normal">
                                    @isset($colors[$key])
                                        <span class="mr-1 inline-block size-2 rounded-full" style="background-color: {{ $colors[$key] }}"></span>
                                    @endisset
                                    {{ $label }}
                                </th>
                                @if ($current)
                                    <td class="pl-3 text-right whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $money->formatAmount($current[$key]) }}</td>
                                @endif
                                <td class="pl-3 text-right font-semibold whitespace-nowrap">{{ $money->formatAmount($proposed[$key]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @unless ($current)
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Chưa có chính sách đang hiệu lực để so sánh.</p>
                @endunless
            </div>
        </div>
    @endisset
</div>
