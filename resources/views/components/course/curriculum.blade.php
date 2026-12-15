@props([
    'sections' => [],
    'totals' => ['sections' => 0, 'lessons' => 0, 'duration_minutes' => 0],
    'initialLimit' => 4,
    'instanceId' => 'curriculum',
])

@php
    $formatDuration = static function (int $minutes): string {
        if ($minutes >= 60) {
            $hours = intdiv($minutes, 60);
            $rem = $minutes % 60;

            return $hours.' giờ'.($rem > 0 ? ' '.$rem.' phút' : '');
        }

        if ($minutes > 0) {
            return $minutes.' phút';
        }

        return '';
    };

    $totalDurationText = $formatDuration((int) ($totals['duration_minutes'] ?? 0));
    $sectionCount = count($sections);
    $hasMoreSections = $initialLimit > 0 && $sectionCount > $initialLimit;
@endphp

<div data-curriculum-root="{{ $instanceId }}">
    <p class="text-xs leading-5 text-muted">
        {{ $totals['sections'] ?? 0 }} chương · {{ $totals['lessons'] ?? 0 }} bài học{{ $totalDurationText !== '' ? ' · '.$totalDurationText : '' }}
    </p>

    @if ($sections === [])
        <div class="mt-4 rounded-2xl border border-line bg-surface p-6 text-sm text-muted">
            Nội dung chi tiết chương trình học đang được cập nhật.
        </div>
    @else
        <div class="mt-4 flex flex-col gap-3">
            @foreach ($sections as $index => $section)
                @php
                    $panelId = $instanceId.'-section-'.$index;
                    $sectionNumber = sprintf('%02d', $index + 1);
                    $sectionDurationText = $formatDuration((int) ($section['duration_minutes'] ?? 0));
                    $isHiddenInitially = $hasMoreSections && $index >= $initialLimit;
                @endphp
                <div
                    @if ($isHiddenInitially) data-extra-section class="hidden overflow-hidden rounded-2xl border border-line bg-surface" @else class="overflow-hidden rounded-2xl border border-line bg-surface" @endif
                >
                    <button
                        type="button"
                        data-accordion-toggle="{{ $panelId }}"
                        aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                        aria-controls="{{ $panelId }}"
                        class="flex min-h-[72px] w-full items-center justify-between gap-4 px-5 py-4 text-left transition-colors hover:bg-canvas/60 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand"
                    >
                        <div class="min-w-0">
                            <p class="font-heading text-sm font-bold text-ink sm:text-[15px]">
                                {{ $sectionNumber }} {{ $section['title'] }}
                            </p>
                            <p class="mt-0.5 text-xs text-muted">
                                {{ $section['lessons_count'] }} bài học{{ $sectionDurationText !== '' ? ' · '.$sectionDurationText : '' }}
                            </p>
                        </div>

                        <svg
                            data-accordion-icon
                            class="size-5 shrink-0 text-muted transition-transform duration-200 {{ $index === 0 ? 'rotate-180' : '' }}"
                            viewBox="0 0 20 20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="m6 8 4 4 4-4" />
                        </svg>
                    </button>

                    <div
                        id="{{ $panelId }}"
                        class="{{ $index === 0 ? '' : 'hidden' }} border-t border-line bg-canvas/40 px-5 py-3"
                    >
                        @if ($section['lessons'] === [])
                            <p class="py-2 text-xs text-muted">Chưa có bài học trong chương này.</p>
                        @else
                            <ul class="divide-y divide-line/70">
                                @foreach ($section['lessons'] as $lesson)
                                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                        <div class="flex min-w-0 items-center gap-2.5">
                                            <span class="inline-flex size-5 shrink-0 items-center justify-center text-brand" aria-hidden="true">
                                                @if ($lesson['media_type'] === 'video')
                                                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">
                                                        <path d="M6.5 4.5 15.5 10l-9 5.5v-11Z" />
                                                    </svg>
                                                @else
                                                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M6 3.5h6l3 3v10a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-12a1 1 0 0 1 1-1Z" />
                                                        <path d="M8 9.5h4M8 12.5h4" />
                                                    </svg>
                                                @endif
                                            </span>
                                            <span class="truncate text-[13px] font-medium text-ink">
                                                {{ $lesson['title'] }}
                                            </span>
                                        </div>

                                        <div class="flex shrink-0 items-center gap-2 text-xs text-muted">
                                            @if ($lesson['has_documents'])
                                                <span class="rounded-full bg-tint px-2 py-0.5 text-[11px] font-medium text-brand">
                                                    Tài liệu
                                                </span>
                                            @endif
                                            @if ($lesson['duration'] > 0)
                                                <span>{{ $lesson['duration'] }} phút</span>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if ($hasMoreSections)
            <div class="mt-4">
                <button
                    type="button"
                    data-show-all-sections
                    class="btn min-h-11 rounded-xl border border-line bg-surface px-5 text-xs font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                >
                    Xem tất cả {{ $sectionCount }} chương
                </button>
            </div>
        @endif
    @endif
</div>
