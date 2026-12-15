@extends('layouts.instructor', [
    'title' => 'Đánh giá khóa học',
    'heading' => 'Đánh giá',
    'activeNav' => 'reviews',
])

@section('content')
    @php
        $summary = $report['summary'];
        $reviews = $report['reviews'];
    @endphp

    <section aria-label="Tổng quan đánh giá" class="grid gap-4 sm:grid-cols-2">
        <article class="rounded-panel border border-line bg-surface p-5">
            <p class="text-sm text-muted">Tổng lượt đánh giá</p>
            <p class="mt-2 font-heading text-3xl font-bold tracking-tight text-ink">{{ number_format($summary['total'], 0, ',', '.') }}</p>
            <p class="mt-2 text-xs text-muted">Các đánh giá công khai trên khóa học của bạn</p>
        </article>

        <article class="rounded-panel border border-line bg-surface p-5">
            <p class="text-sm text-muted">Điểm trung bình</p>
            <p class="mt-2 font-heading text-3xl font-bold tracking-tight text-ink">
                @if ($summary['average'] === null)
                    <span class="text-2xl">Chưa có</span>
                @else
                    {{ number_format($summary['average'], 1, ',', '.') }} <span class="text-amber-500" aria-label="sao">★</span><span class="text-lg font-semibold text-muted"> / 5</span>
                @endif
            </p>
            <p class="mt-2 text-xs text-muted">Tính từ các đánh giá đã được công khai</p>
        </article>
    </section>

    <section aria-labelledby="instructor-reviews-heading" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-5">
            <div>
                <h2 id="instructor-reviews-heading" class="font-heading text-lg font-bold text-ink">Nhận xét từ học viên</h2>
                <p class="mt-1 text-sm text-muted">Danh sách đánh giá thuộc các khóa học của bạn, sắp xếp theo thời gian gửi mới nhất.</p>
            </div>
            <span class="rounded-lg bg-tint px-3 py-2 text-xs font-semibold text-brand">{{ $reviews->total() }} lượt</span>
        </div>

        @if ($reviews->isEmpty())
            <div class="mt-5 rounded-xl border border-dashed border-line bg-canvas px-5 py-10 text-center">
                <div class="mx-auto inline-flex size-12 items-center justify-center rounded-xl bg-tint text-brand" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none">
                        <path d="M12 3.5 14.6 8.8l5.9.85-4.25 4.14 1 5.86L12 16.9l-5.25 2.75 1-5.86L3.5 9.65l5.9-.85L12 3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
                    </svg>
                </div>
                <p class="mt-4 font-semibold text-ink">Chưa có đánh giá nào</p>
                <p class="mt-1 text-sm text-muted">Nhận xét của học viên sẽ hiển thị tại đây sau khi được gửi.</p>
            </div>
        @else
            <div class="divide-y divide-line">
                @foreach ($reviews as $review)
                    @php
                        $learner = $review->enrollment?->learner;
                        $course = $review->enrollment?->course;
                        $rating = (int) $review->rating;
                        $learnerName = filled($learner?->name) ? $learner->name : 'Học viên Learnova';
                    @endphp
                    <article class="py-5 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex min-w-0 items-start gap-3">
                                <div class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-tint font-heading text-sm font-bold text-brand" aria-hidden="true">
                                    {{ mb_strtoupper(mb_substr(trim($learnerName), 0, 1, 'UTF-8'), 'UTF-8') }}
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink">{{ $learnerName }}</p>
                                    <p class="mt-0.5 truncate text-xs text-muted">{{ $course?->title ?? 'Khóa học của bạn' }}</p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 text-xs">
                                <span class="rounded-lg bg-warning-bg px-2.5 py-1 font-semibold text-amber-700" aria-label="{{ $rating }} trên 5 sao">
                                    {{ str_repeat('★', $rating) }}
                                    <span class="ml-1">{{ $rating }}/5</span>
                                </span>
                                <time class="text-muted" datetime="{{ $review->created_at?->toIso8601String() }}">
                                    {{ $review->created_at?->format('d/m/Y H:i') }}
                                </time>
                            </div>
                        </div>

                        <p class="mt-4 whitespace-pre-line pl-[52px] text-sm leading-6 text-ink">
                            {{ filled($review->comment) ? $review->comment : 'Học viên chỉ chấm điểm, không để lại nhận xét.' }}
                        </p>
                    </article>
                @endforeach
            </div>

            @if ($reviews->hasPages())
                <div class="mt-6 border-t border-line pt-5">
                    {{ $reviews->links() }}
                </div>
            @endif
        @endif
    </section>
@endsection
