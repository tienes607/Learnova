@if ($comparison)
    <div class="space-y-4 text-start text-sm" x-data="{ base: 0, onlyChanges: true }">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-semibold">So sánh phiên bản · v{{ $comparison['version'] }}</h3>
            @if (count($comparison['comparisons']) > 1)
                <select aria-label="Phiên bản đối chiếu" x-model.number="base" class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-white/20 dark:bg-gray-900">
                    @foreach ($comparison['comparisons'] as $i => $pair)
                        <option value="{{ $i }}">{{ $pair['label'] }}</option>
                    @endforeach
                </select>
            @endif
        </div>
        @if (filled($comparison['reason']))
            <div class="rounded-lg bg-amber-50 p-3 wrap-anywhere text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                <p class="font-semibold">Lý do từ chối lần trước</p>
                <p class="mt-1 whitespace-pre-line">{{ $comparison['reason'] }}</p>
            </div>
        @endif
        @foreach ($comparison['comparisons'] as $i => $pair)
            <div x-show="base === {{ $i }}" @if ($i > 0) x-cloak @endif class="space-y-3">
                <table class="w-full table-fixed text-start">
                    <thead>
                        <tr class="text-gray-500 dark:text-gray-400">
                            <th class="w-1/4 py-2 text-start font-medium">Nội dung</th>
                            <th class="text-start font-medium">{{ $pair['label'] }}</th>
                            <th class="text-start font-medium">Chờ duyệt · v{{ $comparison['version'] }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 wrap-anywhere dark:divide-white/10">
                        @foreach ($pair['after'] as $key => $value)
                            <tr>
                                <th class="py-2 text-start font-normal">{{ $key }}</th>
                                <td class="pr-2">{{ $pair['before'][$key] }}</td>
                                <td @class(['font-semibold text-primary-700 dark:text-primary-400' => $pair['before'][$key] !== $value])>{{ $value }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($pair['fields'])
                    <p>Thông tin đã sửa · {{ implode(', ', $pair['fields']) }}</p>
                @endif
                <label class="flex cursor-pointer items-center gap-2 py-1 font-medium">
                    <input type="checkbox" x-model="onlyChanges" checked class="rounded border-gray-300">
                    Chỉ xem chương và bài học thay đổi
                </label>
                <div class="max-h-96 space-y-3 overflow-y-auto">
                    @foreach (['chapters' => 'Chương', 'lessons' => 'Bài học'] as $type => $label)
                        @php($changed = count(array_filter($pair[$type], fn ($item) => $item['status'] !== 'Giữ nguyên')))
                        <p class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400">{{ $label }} · {{ $changed }} thay đổi</p>
                        @foreach ($pair[$type] as $item)
                            <div @if ($item['status'] === 'Giữ nguyên') x-cloak x-show="!onlyChanges" @endif
                                class="grid grid-cols-[5rem_minmax(0,1fr)] items-start gap-2 wrap-anywhere">
                                <x-filament::badge :color="match ($item['status']) {
                                    'Thêm' => 'success', 'Xóa' => 'danger', 'Sửa' => 'warning', default => 'gray',
                                }">{{ $item['status'] }}</x-filament::badge>
                                <div>
                                    @if ($item['before'] && $item['before'] !== $item['after'])
                                        <del class="text-gray-500 dark:text-gray-400">{{ $item['before'] }}</del>
                                    @endif
                                    @if ($item['after'])
                                        <p>{{ $item['after'] }}</p>
                                    @endif
                                    @if ($item['changes'])
                                        <p class="text-xs text-gray-600 dark:text-gray-400">Đã sửa {{ implode(', ', $item['changes']) }}</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@endif
