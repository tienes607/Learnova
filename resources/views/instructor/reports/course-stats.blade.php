@extends('layouts.instructor', [
    'title' => 'Thống kê khóa học',
    'heading' => 'Thống kê khóa học',
    'activeNav' => 'courses',
])

@section('page-actions')
    <a href="{{ route('instructor.courses.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink hover:bg-canvas">Khóa học của tôi</a>
@endsection

@section('content')
    @php
        $summary = $report['summary'];
    @endphp

    <section aria-label="Tổng quan khóa học" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ([
            ['label' => 'Tổng số khóa học', 'value' => $summary['total']],
            ['label' => 'Đã xuất bản', 'value' => $summary['published']],
            ['label' => 'Bản nháp', 'value' => $summary['draft']],
            ['label' => 'Chờ duyệt', 'value' => $summary['pending_review']],
            ['label' => 'Bị từ chối', 'value' => $summary['rejected']],
        ] as $stat)
            <article class="rounded-panel border border-line bg-surface p-5">
                <p class="text-sm text-muted">{{ $stat['label'] }}</p>
                <p class="mt-2 font-heading text-3xl font-bold text-ink">{{ number_format($stat['value'], 0, ',', '.') }}</p>
            </article>
        @endforeach
    </section>

    <section aria-labelledby="course-statistics-table" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="course-statistics-table" class="font-heading text-lg font-bold text-ink">Hiệu quả theo khóa học</h2>
                <p class="mt-1 text-sm text-muted">Số liệu được tính riêng từ các khóa học bạn sở hữu.</p>
            </div>
            <span class="rounded-lg bg-tint px-3 py-2 text-xs font-semibold text-brand">{{ $report['courses']->count() }} khóa học</span>
        </div>

        @if ($report['courses']->isEmpty())
            <div class="mt-5 rounded-xl border border-dashed border-line bg-canvas px-5 py-10 text-center">
                <p class="font-semibold text-ink">Chưa có khóa học để thống kê</p>
                <a href="{{ route('instructor.courses.create') }}" class="learnova-primary mt-4">Tạo khóa học</a>
            </div>
        @else
            <div class="mt-5 overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="border-y border-line bg-canvas text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Khóa học</th>
                            <th class="px-4 py-3 font-semibold">Trạng thái</th>
                            <th class="px-4 py-3 text-right font-semibold">Học viên</th>
                            <th class="px-4 py-3 text-right font-semibold">Đánh giá</th>
                            <th class="px-4 py-3 text-right font-semibold">Điểm TB</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($report['courses'] as $course)
                            @php
                                $status = match (true) {
                                    $course->latestSubmission?->status === 'pending' => ['label' => 'Chờ duyệt', 'class' => 'bg-warning-bg text-warning'],
                                    $course->latestSubmission?->status === 'rejected' => ['label' => 'Bị từ chối', 'class' => 'bg-danger-bg text-danger'],
                                    $course->status === 'published' => ['label' => 'Đã xuất bản', 'class' => 'bg-success-bg text-success'],
                                    default => ['label' => 'Bản nháp', 'class' => 'bg-canvas text-muted'],
                                };
                            @endphp
                            <tr class="align-middle">
                                <td class="px-4 py-4"><p class="max-w-sm font-semibold text-ink">{{ $course->title }}</p><p class="mt-1 text-xs text-muted">{{ $course->category?->name ?? 'Chưa phân loại' }}</p></td>
                                <td class="px-4 py-4"><span class="rounded-md px-2 py-1 text-xs font-medium {{ $status['class'] }}">{{ $status['label'] }}</span></td>
                                <td class="px-4 py-4 text-right font-medium text-ink">{{ number_format($course->learners_count, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-ink">{{ number_format($course->reviews_count, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right font-semibold text-ink">{{ $course->average_rating === null ? '—' : number_format((float) $course->average_rating, 1, ',', '.').' / 5' }}</td>
                                <td class="px-4 py-4 text-right">
                                    <div class="flex flex-wrap justify-end gap-3">
                                        <a class="font-semibold text-brand hover:underline" href="{{ route('instructor.courses.rating', $course) }}">Rating</a>
                                        <a class="font-semibold text-ink hover:text-brand hover:underline" href="{{ route('instructor.courses.edit', $course) }}">Quản lý</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
