@extends('layouts.instructor', [
    'title' => 'Rating khóa học',
    'heading' => 'Rating khóa học',
    'activeNav' => 'courses',
])

@section('page-actions')
    <a href="{{ route('instructor.courses.statistics') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
        Quay lại thống kê
    </a>
@endsection

@section('content')
    @php
        $summary = $report['summary'];
        $reviews = $report['reviews'];
    @endphp

    <section class="rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-5">
            <div>
                <p class="text-xs font-semibold tracking-wide text-brand uppercase">Chi tiết khóa học</p>
                <h2 class="mt-2 font-heading text-2xl font-bold tracking-tight text-ink">{{ $course->title }}</h2>
                <p class="mt-1 text-sm text-muted">Rating được tính từ các đánh giá công khai của học viên.</p>
            </div>
            <span class="rounded-lg bg-tint px-3 py-2 text-xs font-semibold text-brand">{{ $summary['total'] }} lượt đánh giá</span>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[220px_minmax(0,1fr)] lg:items-center">
            <div class="rounded-xl bg-canvas p-5 text-center">
                <p class="font-heading text-5xl font-bold tracking-tight text-ink">
                    {{ $summary['average'] === null ? '—' : number_format($summary['average'], 1, ',', '.') }}
                </p>
                <div class="mt-2 text-xl tracking-[0.2em] text-amber-500" aria-label="Điểm trung bình trên 5 sao">★★★★★</div>
                <p class="mt-2 text-xs text-muted">Điểm trung bình trên 5</p>
            </div>

            <div class="flex flex-col gap-3" aria-label="Phân bố rating từ 1 đến 5 sao">
                @foreach (range(5, 1) as $rating)
                    @php
                        $count = $summary['rating_counts'][$rating];
                        $percent = $summary['total'] > 0 ? (int) round(($count / $summary['total']) * 100) : 0;
                    @endphp
                    <div class="grid grid-cols-[52px_minmax(0,1fr)_36px] items-center gap-3 text-sm">
                        <span class="font-medium text-ink">{{ $rating }} sao</span>
                        <div class="h-2 overflow-hidden rounded-full bg-canvas">
                            <div class="h-full rounded-full bg-brand transition-all" style="width: {{ $percent }}%"></div>
                        </div>
                        <span class="text-right text-muted tabular-nums">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section aria-labelledby="course-rating-reviews" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-5">
            <div>
                <h2 id="course-rating-reviews" class="font-heading text-lg font-bold text-ink">Đánh giá của học viên</h2>
                <p class="mt-1 text-sm text-muted">Chi tiết rating và nhận xét gửi cho khóa học này.</p>
            </div>
            <span class="rounded-lg bg-tint px-3 py-2 text-xs font-semibold text-brand">{{ $reviews->total() }} lượt</span>
        </div>

        @if ($reviews->isEmpty())
            <p class="mt-5 rounded-xl border border-dashed border-line bg-canvas px-5 py-8 text-center text-sm text-muted">Khóa học chưa có đánh giá nào.</p>
        @else
            <div class="divide-y divide-line">
                @foreach ($reviews as $review)
                    @php
                        $learnerName = filled($review->enrollment?->learner?->name) ? $review->enrollment->learner->name : 'Học viên Learnova';
                    @endphp
                    <article class="py-5 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-ink">{{ $learnerName }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $review->created_at?->format('d/m/Y H:i') }}</p>
                            </div>
                            <span class="rounded-lg bg-warning-bg px-2.5 py-1 text-xs font-semibold text-amber-700" aria-label="{{ $review->rating }} trên 5 sao">
                                {{ str_repeat('★', (int) $review->rating) }} <span class="ml-1">{{ $review->rating }}/5</span>
                            </span>
                        </div>
                        <p class="mt-3 whitespace-pre-line text-sm leading-6 text-ink">{{ filled($review->comment) ? $review->comment : 'Học viên chỉ chấm điểm, không để lại nhận xét.' }}</p>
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
