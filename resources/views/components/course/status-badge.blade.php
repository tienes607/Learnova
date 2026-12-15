@props([
    'course',
])

@php
    $statusMeta = match ($course->status) {
        'published' => ['label' => 'Đã xuất bản', 'classes' => 'bg-success-bg text-success'],
        'unpublished' => ['label' => 'Đã ẩn', 'classes' => 'bg-canvas text-muted'],
        default => ['label' => 'Bản nháp', 'classes' => 'bg-canvas text-muted'],
    };

    $submission = $course->latestSubmission;
    $submissionMeta = match ($submission?->status) {
        'pending' => ['label' => 'Chờ duyệt', 'classes' => 'bg-warning-bg text-warning'],
        'rejected' => ['label' => 'Bị từ chối', 'classes' => 'bg-danger-bg text-danger'],
        default => null,
    };
@endphp

<div {{ $attributes->class(['flex flex-wrap items-center gap-1.5']) }}>
    <span class="inline-flex items-center rounded-full px-3 py-1.5 text-[11px] leading-[18px] font-medium {{ $statusMeta['classes'] }}">
        {{ $statusMeta['label'] }}
    </span>

    @if ($submissionMeta !== null)
        <span
            @if ($submission?->status === 'rejected' && filled($submission->reason))
                title="{{ $submission->reason }}"
            @endif
            class="inline-flex items-center rounded-full px-3 py-1.5 text-[11px] leading-[18px] font-medium {{ $submissionMeta['classes'] }}"
        >
            {{ $submissionMeta['label'] }}
        </span>
    @endif

    @if ($course->blocked_at !== null)
        <span
            @if (filled($course->block_reason))
                title="{{ $course->block_reason }}"
            @endif
            class="inline-flex items-center rounded-full bg-danger-bg px-3 py-1.5 text-[11px] leading-[18px] font-semibold text-danger"
        >
            Đang bị khóa
        </span>
    @endif
</div>
