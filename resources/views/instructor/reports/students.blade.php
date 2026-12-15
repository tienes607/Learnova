@extends('layouts.instructor', [
    'title' => 'Học viên',
    'heading' => 'Học viên',
    'activeNav' => 'students',
])

@section('content')
    @php($summary = $report['summary'])
    <section aria-label="Tổng quan học viên" class="grid gap-4 sm:grid-cols-3">
        <article class="rounded-panel border border-line bg-surface p-5"><p class="text-sm text-muted">Học viên duy nhất</p><p class="mt-2 font-heading text-3xl font-bold text-ink">{{ number_format($summary['unique'], 0, ',', '.') }}</p><p class="mt-2 text-xs text-muted">Tính trên toàn bộ khóa học của bạn</p></article>
        <article class="rounded-panel border border-line bg-surface p-5"><p class="text-sm text-muted">Tổng lượt ghi danh</p><p class="mt-2 font-heading text-3xl font-bold text-ink">{{ number_format($summary['enrollments'], 0, ',', '.') }}</p><p class="mt-2 text-xs text-muted">Bao gồm các quyền học còn hiệu lực</p></article>
        <article class="rounded-panel border border-line bg-surface p-5"><p class="text-sm text-muted">Ghi danh 30 ngày qua</p><p class="mt-2 font-heading text-3xl font-bold text-ink">{{ number_format($summary['recent'], 0, ',', '.') }}</p><p class="mt-2 text-xs text-muted">Học viên mới trong tháng gần nhất</p></article>
    </section>

    <section aria-labelledby="students-by-course" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <h2 id="students-by-course" class="font-heading text-lg font-bold text-ink">Học viên theo khóa học</h2>
        <p class="mt-1 text-sm text-muted">Chỉ các lượt ghi danh vào khóa học của tài khoản hiện tại.</p>
        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[560px] text-left text-sm">
                <thead class="border-y border-line bg-canvas text-xs uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Khóa học</th><th class="px-4 py-3">Trạng thái</th><th class="px-4 py-3 text-right">Số học viên</th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($report['courses'] as $course)
                        <tr><td class="px-4 py-4 font-semibold text-ink">{{ $course->title }}</td><td class="px-4 py-4 text-muted">{{ $course->status === 'published' ? 'Đã xuất bản' : 'Chưa xuất bản' }}</td><td class="px-4 py-4 text-right font-semibold text-ink">{{ number_format($course->learners_count, 0, ',', '.') }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-10 text-center text-muted">Chưa có khóa học để thống kê.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section aria-labelledby="recent-students" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex items-center justify-between gap-3"><div><h2 id="recent-students" class="font-heading text-lg font-bold text-ink">Ghi danh gần đây</h2><p class="mt-1 text-sm text-muted">Tối đa 50 lượt ghi danh mới nhất.</p></div><span class="rounded-lg bg-tint px-3 py-2 text-xs font-semibold text-brand">{{ $report['students']->count() }} lượt</span></div>
        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[680px] text-left text-sm"><thead class="border-y border-line bg-canvas text-xs uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Học viên</th><th class="px-4 py-3">Email</th><th class="px-4 py-3">Khóa học</th><th class="px-4 py-3 text-right">Ngày ghi danh</th></tr></thead><tbody class="divide-y divide-line">
                @forelse ($report['students'] as $enrollment)
                    <tr><td class="px-4 py-4 font-semibold text-ink">{{ $enrollment->learner?->name ?? 'Học viên' }}</td><td class="px-4 py-4 text-muted">{{ $enrollment->learner?->email ?? '—' }}</td><td class="px-4 py-4 text-ink">{{ $enrollment->course?->title ?? '—' }}</td><td class="px-4 py-4 text-right text-muted">{{ $enrollment->enrolled_at?->format('d/m/Y') }}</td></tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-muted">Chưa có học viên ghi danh.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </section>
@endsection
