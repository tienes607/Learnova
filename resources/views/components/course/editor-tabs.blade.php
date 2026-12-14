@props([
    'course',
    'active' => 'info',
])

@php
    $canNavigate = $course->exists;
@endphp

<nav aria-label="Các bước xây dựng khóa học" class="mb-6">
    <ol class="grid max-w-4xl gap-3 text-center text-[13px] leading-[22px] font-semibold sm:grid-cols-3">
        <li>
            @if ($active === 'info')
                <span aria-current="step" class="flex min-h-[46px] items-center justify-center rounded-xl bg-brand px-4 py-3 text-white">
                    1. Thông tin khóa học
                </span>
            @elseif ($canNavigate)
                <a
                    href="{{ route('instructor.courses.edit', $course) }}"
                    class="flex min-h-[46px] items-center justify-center rounded-xl border border-line bg-surface px-4 py-3 text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    1. Thông tin khóa học
                </a>
            @else
                <span aria-disabled="true" class="flex min-h-[46px] items-center justify-center rounded-xl border border-line bg-surface px-4 py-3 text-muted">
                    1. Thông tin khóa học
                </span>
            @endif
        </li>

        <li>
            @if ($active === 'curriculum')
                <span aria-current="step" class="flex min-h-[46px] items-center justify-center rounded-xl bg-brand px-4 py-3 text-white">
                    2. Nội dung &amp; bài học
                </span>
            @elseif ($canNavigate)
                <a
                    href="{{ route('instructor.courses.curriculum', $course) }}"
                    class="flex min-h-[46px] items-center justify-center rounded-xl border border-line bg-surface px-4 py-3 text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    2. Nội dung &amp; bài học
                </a>
            @else
                <span
                    aria-disabled="true"
                    title="Lưu thông tin khóa học trước khi soạn chương và bài học"
                    class="flex min-h-[46px] cursor-not-allowed items-center justify-center rounded-xl border border-line bg-surface px-4 py-3 text-muted"
                >
                    2. Nội dung &amp; bài học
                </span>
            @endif
        </li>

        <li>
            @if ($active === 'curriculum')
                <button
                    type="button"
                    wire:click="submitForReview"
                    wire:confirm="Gửi phiên bản đã lưu để kiểm duyệt? Khóa học sẽ tự động xuất bản khi được duyệt."
                    wire:loading.attr="disabled"
                    class="flex min-h-[46px] w-full items-center justify-center rounded-xl border border-brand bg-tint px-4 py-3 text-brand transition-colors hover:bg-brand hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait"
                >
                    <span wire:loading.remove wire:target="submitForReview">3. Gửi duyệt</span>
                    <span wire:loading wire:target="submitForReview">Đang kiểm tra nội dung…</span>
                </button>
            @else
                <span aria-disabled="true" title="Gửi duyệt tại bước Nội dung &amp; bài học" class="flex min-h-[46px] items-center justify-center rounded-xl border border-line bg-surface px-4 py-3 text-muted">
                    3. Gửi duyệt
                </span>
            @endif
        </li>
    </ol>
</nav>

@if ($course->exists && $course->latestSubmission?->status === 'rejected')
    <div role="note" class="mb-6 rounded-xl bg-warning-bg px-5 py-4 text-sm text-warning">
        <p class="font-semibold">Cần chỉnh sửa trước khi gửi duyệt lại</p>
        <p class="mt-1 whitespace-pre-line wrap-anywhere">{{ $course->latestSubmission->reason }}</p>
    </div>
@endif
