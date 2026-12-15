@extends('layouts.instructor', [
    'title' => 'Báo cáo doanh thu',
    'heading' => 'Báo cáo doanh thu',
    'activeNav' => 'revenue',
])

@section('content')
    @php($summary = $report['summary'])
    <form method="get" class="rounded-panel border border-line bg-surface p-4 sm:p-5" aria-label="Bộ lọc doanh thu">
        <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-[1fr_1fr_auto]">
            <label class="text-sm font-semibold text-ink">Khoảng nhanh
                <select name="period" class="learnova-control mt-2" onchange="this.form.submit()">
                    @foreach (['7_days' => '7 ngày gần nhất', '30_days' => '30 ngày gần nhất', '3_months' => '3 tháng gần nhất', '12_months' => '12 tháng gần nhất'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['period'] ?? '30_days') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-semibold text-ink">Từ ngày
                <input type="date" name="start_date" value="{{ $filters['startDate'] ?? '' }}" class="learnova-control mt-2">
            </label>
            <label class="text-sm font-semibold text-ink">Đến ngày
                <input type="date" name="end_date" value="{{ $filters['endDate'] ?? '' }}" class="learnova-control mt-2">
            </label>
            <button type="submit" class="learnova-primary self-end">Áp dụng</button>
        </div>
        @if ($errors->any())<p role="alert" class="mt-3 text-sm text-danger">{{ $errors->first() }}</p>@endif
        <p class="mt-3 text-xs text-muted">Kỳ báo cáo: {{ $report['start']->format('d/m/Y') }} – {{ $report['end']->format('d/m/Y') }}. Chỉ giao dịch đã xác minh được tính.</p>
    </form>

    @if ($summary['requires_review'])
        <p role="status" class="mt-4 rounded-xl border border-warning/20 bg-warning-bg px-4 py-3 text-sm text-warning">Số dư hiện cần quản trị viên kiểm tra; số tiền khả dụng có thể chưa được hiển thị đầy đủ.</p>
    @endif

    <section aria-label="Tổng quan doanh thu" class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ([
            ['label' => 'Thanh toán đã xác minh', 'value' => $summary['payment_total'], 'hint' => $summary['payment_count'].' giao dịch'],
            ['label' => 'Doanh thu giảng viên', 'value' => $summary['earned_total'], 'hint' => 'Phần được hưởng trong kỳ'],
            ['label' => 'Hoàn tiền / điều chỉnh', 'value' => $summary['adjustment_total'], 'hint' => 'Điều chỉnh đã xác nhận'],
            ['label' => 'Đã chi trả', 'value' => $summary['paid_total'], 'hint' => 'Lệnh chi trả thành công trong kỳ'],
            ['label' => 'Còn chờ chi trả', 'value' => $summary['available_total'], 'hint' => 'Số dư khả dụng hiện tại'],
        ] as $stat)
            <article class="rounded-panel border border-line bg-surface p-5"><p class="text-sm text-muted">{{ $stat['label'] }}</p><p class="mt-2 break-words font-heading text-2xl font-bold text-ink">{{ $stat['value'] }}</p><p class="mt-2 text-xs text-muted">{{ $stat['hint'] }}</p></article>
        @endforeach
    </section>

    <section aria-labelledby="revenue-by-course" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <h2 id="revenue-by-course" class="font-heading text-lg font-bold text-ink">Doanh thu theo khóa học</h2>
        <p class="mt-1 text-sm text-muted">Các khoản thanh toán đã xác minh thuộc những khóa học của bạn.</p>
        <div class="mt-5 overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm"><thead class="border-y border-line bg-canvas text-xs uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Khóa học</th><th class="px-4 py-3 text-right">Giao dịch</th><th class="px-4 py-3 text-right">Thanh toán</th><th class="px-4 py-3 text-right">Được hưởng</th><th class="px-4 py-3 text-right">Điều chỉnh</th></tr></thead><tbody class="divide-y divide-line">
            @forelse ($report['courses'] as $course)
                <tr><td class="px-4 py-4 font-semibold text-ink">{{ $course->title }}</td><td class="px-4 py-4 text-right text-ink">{{ number_format($course->payment_count, 0, ',', '.') }}</td><td class="px-4 py-4 text-right text-ink">{{ $course->payment_total_label }}</td><td class="px-4 py-4 text-right font-semibold text-ink">{{ $course->earned_total_label }}</td><td class="px-4 py-4 text-right text-ink">{{ $course->adjustment_total_label }}</td></tr>
            @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-muted">Chưa có thanh toán đã xác minh trong kỳ.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section aria-labelledby="revenue-adjustments" class="mt-5 rounded-panel border border-line bg-surface p-5 sm:p-6">
        <h2 id="revenue-adjustments" class="font-heading text-lg font-bold text-ink">Hoàn tiền & điều chỉnh</h2>
        <p class="mt-1 text-sm text-muted">Các bút toán ảnh hưởng đến phần doanh thu của bạn.</p>
        <div class="mt-5 overflow-x-auto"><table class="w-full min-w-[700px] text-left text-sm"><thead class="border-y border-line bg-canvas text-xs uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Giao dịch gốc</th><th class="px-4 py-3">Khóa học</th><th class="px-4 py-3">Thời điểm</th><th class="px-4 py-3">Lý do</th><th class="px-4 py-3 text-right">Điều chỉnh</th></tr></thead><tbody class="divide-y divide-line">
            @forelse ($report['adjustments'] as $adjustment)
                <tr><td class="px-4 py-4 font-medium text-ink">{{ $adjustment->allocation?->payment?->order?->order_number ?? '—' }}</td><td class="px-4 py-4 text-ink">{{ $adjustment->allocation?->payment?->order?->course?->title ?? '—' }}</td><td class="px-4 py-4 text-muted">{{ $adjustment->effective_at?->format('d/m/Y') }}</td><td class="max-w-xs px-4 py-4 text-muted">{{ $adjustment->reason ?? 'Điều chỉnh tài chính' }}</td><td class="px-4 py-4 text-right font-semibold text-ink">{{ $adjustment->instructor_delta_label }}</td></tr>
            @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-muted">Không có hoàn tiền hoặc điều chỉnh trong kỳ.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
@endsection
