@props([
    'completed' => 0,
    'total' => 0,
    'percent' => null,
])

@php
    $safeTotal = max(0, (int) $total);
    $safeCompleted = max(0, min($safeTotal, (int) $completed));
    $computedPercent = $percent !== null
        ? max(0, min(100, (int) $percent))
        : ($safeTotal > 0 ? (int) round(($safeCompleted / $safeTotal) * 100) : 0);
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-2']) }}>
    <div class="flex items-center justify-between gap-2 text-xs text-muted tabular-nums">
        <span data-course-progress-text>
            {{ $safeCompleted }} / {{ $safeTotal }} bài học đã hoàn thành
        </span>
        <span data-course-progress-percent class="font-semibold text-ink">
            {{ $computedPercent }}%
        </span>
    </div>
    <div class="h-2 w-full overflow-hidden rounded-full bg-tint">
        <div
            data-course-progress-bar
            role="progressbar"
            aria-label="Tiến độ hoàn thành khóa học"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="{{ $computedPercent }}"
            style="width: {{ $computedPercent }}%;"
            class="h-full rounded-full bg-brand transition-all duration-300"
        ></div>
    </div>
</div>
