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

    <section id="student-list" aria-labelledby="student-list-heading" class="mt-5 scroll-mt-20 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <div class="flex items-center justify-between gap-3">
            <h2 id="student-list-heading" class="font-heading text-lg font-bold text-ink">Danh sách ghi danh</h2>
            <span class="shrink-0 rounded-lg bg-tint px-3 py-2 text-xs font-semibold text-brand">{{ number_format($report['students']->total(), 0, ',', '.') }} lượt</span>
        </div>

        @if ($errors->any())
            <p role="alert" class="mt-4 rounded-xl bg-danger-bg px-4 py-3 text-sm text-danger">{{ $errors->first() }}</p>
        @endif

        <form method="GET" action="{{ route('instructor.students.index') }}#student-list" class="mt-5 grid grid-cols-1 items-end gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
            <div>
                <label for="student-search" class="mb-2 block text-sm font-semibold text-ink">Tìm học viên</label>
                <input id="student-search" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Tên hoặc email" class="learnova-control h-12 py-0">
            </div>
            <div>
                <label for="student-course" class="mb-2 block text-sm font-semibold text-ink">Khóa học</label>
                <select id="student-course" name="course_id" class="learnova-control h-12 py-0">
                    <option value="">Tất cả khóa học</option>
                    @foreach ($report['courses'] as $course)
                        <option value="{{ $course->id }}" @selected($filters['course_id'] === $course->id)>{{ $course->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-3">
                <button type="submit" class="learnova-primary h-12">Lọc</button>
                @if ($filters['q'] !== null || $filters['course_id'] !== null)
                    <a href="{{ route('instructor.students.index') }}#student-list" class="inline-flex min-h-11 items-center px-2 text-sm font-semibold text-brand hover:underline">Xóa bộ lọc</a>
                @endif
            </div>
        </form>

        @if ($report['students']->isEmpty())
            <p class="mt-5 border-t border-line py-10 text-center text-sm text-muted">{{ $filters['q'] !== null || $filters['course_id'] !== null ? 'Không tìm thấy học viên phù hợp.' : 'Chưa có học viên ghi danh.' }}</p>
        @else
            <div class="mt-5 overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm"><thead class="border-y border-line bg-canvas text-xs uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Học viên</th><th class="px-4 py-3">Email</th><th class="px-4 py-3">Khóa học</th><th class="px-4 py-3 text-right">Ngày ghi danh</th></tr></thead><tbody class="divide-y divide-line">
                    @foreach ($report['students'] as $enrollment)
                        <tr><td class="px-4 py-4 font-semibold text-ink">{{ $enrollment->learner?->name ?? 'Học viên' }}</td><td class="px-4 py-4 text-muted">{{ $enrollment->learner?->email ?? '—' }}</td><td class="px-4 py-4 text-ink">{{ $enrollment->course?->title ?? '—' }}</td><td class="px-4 py-4 text-right text-muted">{{ $enrollment->enrolled_at?->format('d/m/Y') }}</td></tr>
                    @endforeach
                </tbody></table>
            </div>
        @endif
        @if ($report['students']->hasPages())
            <div class="mt-5">{{ $report['students']->links() }}</div>
        @endif
    </section>
@endsection
