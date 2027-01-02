@extends('layouts.instructor', [
    'title' => 'Tổng quan giảng dạy',
    'heading' => $heading,
    'activeNav' => 'dashboard',
])

@section('page-actions')
    <a href="{{ route('instructor.courses.create') }}" class="learnova-primary">+ Tạo khóa học</a>
@endsection

@section('content')
    @if ($metrics['revenue']['requires_review'])
        <p role="status" class="mb-5 rounded-xl border border-warning/20 bg-warning-bg px-4 py-3 text-sm text-warning">
            Số liệu doanh thu đang cần được kiểm tra. Vui lòng liên hệ quản trị viên để đối soát.
        </p>
    @endif

    <section aria-label="Chỉ số tổng quan" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <article class="rounded-panel border border-line bg-surface p-5">
            <p class="text-sm text-muted">Tổng số khóa học</p>
            <p class="mt-2 font-heading text-3xl font-bold tracking-tight text-ink">{{ number_format($metrics['courses']['total'], 0, ',', '.') }}</p>
            <p class="mt-2 text-xs text-muted">
                {{ number_format($metrics['courses']['published'], 0, ',', '.') }} đã xuất bản
                · {{ number_format($metrics['courses']['pending_review'], 0, ',', '.') }} chờ duyệt
            </p>
        </article>

        <article class="rounded-panel border border-line bg-surface p-5">
            <p class="text-sm text-muted">Học viên duy nhất</p>
            <p class="mt-2 font-heading text-3xl font-bold tracking-tight text-ink">{{ number_format($metrics['learners']['unique'], 0, ',', '.') }}</p>
            <p class="mt-2 text-xs text-muted">
                {{ number_format($metrics['learners']['enrollments'], 0, ',', '.') }} lượt ghi danh
                · {{ number_format($metrics['learners']['recent_enrollments'], 0, ',', '.') }} trong 30 ngày qua
            </p>
        </article>

        <article class="rounded-panel border border-line bg-surface p-5">
            <p class="text-sm text-muted">Doanh thu đã được hưởng</p>
            <p class="mt-2 break-words font-heading text-2xl font-bold tracking-tight text-ink">{{ $metrics['revenue']['earned'] }}</p>
            <p class="mt-2 text-xs text-muted">Từ các khoản thanh toán đã xác nhận</p>
        </article>

        <article class="rounded-panel border border-line bg-surface p-5">
            <p class="text-sm text-muted">Đánh giá trung bình</p>
            <p class="mt-2 font-heading text-3xl font-bold tracking-tight text-ink">
                @if ($metrics['reviews']['average'] === null)
                    <span class="text-2xl">Chưa có</span>
                @else
                    {{ number_format($metrics['reviews']['average'], 1, ',', '.') }} <span class="text-amber-500" aria-label="sao">★</span><span class="text-lg font-semibold text-muted"> / 5</span>
                @endif
            </p>
            <p class="mt-2 text-xs text-muted">{{ number_format($metrics['reviews']['count'], 0, ',', '.') }} đánh giá công khai</p>
        </article>
    </section>

    <div class="mt-5 grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1.8fr)_minmax(16rem,1fr)]">
        <section aria-labelledby="instructor-revenue-heading" class="rounded-panel border border-line bg-surface p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="instructor-revenue-heading" class="font-heading text-lg font-bold text-ink">Doanh thu giảng viên</h2>
                    <p class="mt-1 text-xs text-muted">Doanh thu đủ điều kiện chi trả · {{ $metrics['period_label'] }}</p>
                </div>
                <a href="{{ route('instructor.revenue.index') }}" class="text-sm font-semibold text-brand hover:underline">Xem chi tiết</a>
            </div>

            <div tabindex="0" role="group" aria-label="Doanh thu theo tháng, cuộn ngang để xem thêm" class="relative mt-6 overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                <div role="img" aria-label="Biểu đồ doanh thu đủ điều kiện trong 6 tháng gần nhất" class="grid min-w-[30rem] grid-cols-6 items-end gap-3 border-b border-line px-1 pb-2 sm:gap-5">
                    @foreach ($metrics['monthly_revenue'] as $month)
                        <div class="flex min-w-0 flex-col items-center gap-2">
                            <span class="max-w-full truncate text-[10px] text-muted" title="{{ $month['amount_label'] }}">{{ $month['amount_label'] }}</span>
                            <div class="flex h-28 w-full items-end justify-center">
                                <div class="w-full max-w-12 rounded-t-md bg-brand/35" style="height: {{ $month['bar_height'] }}%" aria-hidden="true"></div>
                            </div>
                            <span class="text-[11px] text-muted">{{ $month['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Đã chi trả</p>
                    <p class="mt-1 font-heading text-lg font-bold text-ink">{{ $metrics['revenue']['paid'] }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Còn chờ chi trả</p>
                    <p class="mt-1 font-heading text-lg font-bold text-ink">{{ $metrics['revenue']['available'] }}</p>
                </div>
            </div>
            @if ($metrics['revenue']['payouts_blocked'])
                <p class="mt-3 text-xs text-warning">Tài khoản hiện bị hạn chế nhận chi trả.</p>
            @endif
        </section>

        <section aria-labelledby="course-status-heading" class="rounded-panel border border-line bg-surface p-5 sm:p-6">
            <h2 id="course-status-heading" class="font-heading text-lg font-bold text-ink">Trạng thái khóa học</h2>
            <p class="mt-1 text-xs text-muted">Theo dõi tình hình nội dung</p>
            <dl class="mt-5 divide-y divide-line">
                <div class="flex items-center justify-between gap-3 py-3 first:pt-0">
                    <dt class="text-sm text-muted">Đã xuất bản</dt>
                    <dd class="rounded-md bg-canvas px-2.5 py-1 text-sm font-semibold text-ink">{{ number_format($metrics['courses']['published'], 0, ',', '.') }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 py-3">
                    <dt class="text-sm text-muted">Bản nháp</dt>
                    <dd class="rounded-md bg-canvas px-2.5 py-1 text-sm font-semibold text-ink">{{ number_format($metrics['courses']['draft'], 0, ',', '.') }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 py-3">
                    <dt class="text-sm text-muted">Chờ duyệt</dt>
                    <dd class="rounded-md bg-canvas px-2.5 py-1 text-sm font-semibold text-ink">{{ number_format($metrics['courses']['pending_review'], 0, ',', '.') }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 py-3 last:pb-0">
                    <dt class="text-sm text-muted">Bị từ chối</dt>
                    <dd class="rounded-md bg-canvas px-2.5 py-1 text-sm font-semibold text-ink">{{ number_format($metrics['courses']['rejected'], 0, ',', '.') }}</dd>
                </div>
            </dl>
        </section>
    </div>

    <section aria-labelledby="recent-courses-heading" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="recent-courses-heading" class="font-heading text-lg font-bold text-ink">Khóa học gần đây</h2>
                <p class="mt-1 text-xs text-muted">Quản lý và tiếp tục phát triển nội dung của bạn</p>
            </div>
            <a href="{{ route('instructor.courses.index') }}" class="text-sm font-semibold text-brand hover:underline">Tất cả khóa học</a>
        </div>

        @if ($metrics['recent_courses']->isEmpty())
            <div class="mt-5 rounded-xl border border-dashed border-line bg-canvas px-5 py-8 text-center">
                <p class="font-semibold text-ink">Bạn chưa tạo khóa học nào</p>
                <p class="mt-1 text-sm text-muted">Tạo khóa học đầu tiên để bắt đầu xây dựng nội dung giảng dạy.</p>
                <a href="{{ route('instructor.courses.create') }}" class="learnova-primary mt-4">Tạo khóa học</a>
            </div>
        @else
            <ul class="mt-4 divide-y divide-line">
                @foreach ($metrics['recent_courses'] as $course)
                    @php
                        $status = match (true) {
                            $course->latestSubmission?->status === 'pending' => ['label' => 'Chờ duyệt', 'class' => 'bg-warning-bg text-warning'],
                            $course->latestSubmission?->status === 'rejected' => ['label' => 'Bị từ chối', 'class' => 'bg-danger-bg text-danger'],
                            $course->status === 'published' => ['label' => 'Đã xuất bản', 'class' => 'bg-success-bg text-success'],
                            $course->status === 'unpublished' => ['label' => 'Đã ẩn', 'class' => 'bg-canvas text-muted'],
                            default => ['label' => 'Bản nháp', 'class' => 'bg-canvas text-muted'],
                        };
                        $monogram = mb_strtoupper(mb_substr(trim($course->title), 0, 1, 'UTF-8'), 'UTF-8');
                    @endphp
                    <li class="flex flex-wrap items-center gap-3 py-4 first:pt-1 last:pb-1 sm:gap-4">
                        <div aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-lg border border-line bg-canvas font-heading text-sm font-bold text-muted">
                            {{ $monogram !== '' ? $monogram : 'KH' }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-ink">{{ $course->title }}</p>
                            <span class="mt-1 inline-flex rounded-md px-2 py-0.5 text-xs font-medium {{ $status['class'] }}">{{ $status['label'] }}</span>
                        </div>
                        <a href="{{ route('instructor.courses.edit', $course) }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                            Quản lý
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
