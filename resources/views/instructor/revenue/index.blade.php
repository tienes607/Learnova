@extends('layouts.instructor', [
    'title' => 'Số dư & chi trả',
    'heading' => 'Số dư & chi trả',
    'activeNav' => 'payouts',
])

@php
    use App\Models\Payout;
    use App\Models\RevenuePolicy;
    use App\Services\InstructorRevenueSummary;
    use Brick\Math\BigDecimal;

    $formatter = app(InstructorRevenueSummary::class);
    $payoutAccount = $overview['payout_account'] ?? [];
    $savedBank = $payoutAccount['bank_name'] ?? null;
    $savedNumber = $payoutAccount['account_number'] ?? null;
    $savedHolder = $payoutAccount['account_holder'] ?? null;
    $hasSavedAccount = filled($savedBank) && filled($savedNumber);

    $baseQuery = array_filter([
        'start_date' => $filters['start_date'],
        'end_date' => $filters['end_date'],
        'course_id' => $filters['course_id'],
    ], fn (mixed $v): bool => $v !== null && $v !== '');

    $hasAnyFilter = $filters['start_date'] !== null
        || $filters['end_date'] !== null
        || $filters['course_id'] !== null
        || $filters['status'] !== null;

    $tabs = [
        [
            'key' => 'allocations',
            'label' => 'Lịch sử chia doanh thu',
            'href' => route('instructor.payouts.index', array_merge($baseQuery, ['tab' => 'allocations'])),
        ],
        [
            'key' => 'payouts',
            'label' => 'Lịch sử chi trả',
            'href' => route('instructor.payouts.index', array_merge($baseQuery, ['tab' => 'payouts'])),
        ],
        [
            'key' => 'adjustments',
            'label' => 'Hoàn tiền & điều chỉnh',
            'href' => route('instructor.payouts.index', array_merge($baseQuery, ['tab' => 'adjustments'])),
        ],
    ];

    $statusOptions = match ($activeTab) {
        'payouts' => $payoutStatusLabels,
        'adjustments' => [
            'effective' => 'Đã áp dụng',
            'upcoming' => 'Chờ hiệu lực',
        ],
        default => [
            'eligible' => 'Qua thời gian chờ',
            'held' => 'Chờ đối soát',
            'pending' => 'Có tiền chờ chi',
            'paid' => 'Có tiền đã chi',
            'disputed' => 'Đang tranh chấp',
        ],
    };

    $infoBannerText = match ($activeTab) {
        'payouts' => 'Khi lọc theo khóa học, bảng hiển thị phần tiền của khóa học đó. Mở chi tiết để xem tổng tiền của lệnh.',
        'adjustments' => 'Các bút toán điều chỉnh tham chiếu giao dịch gốc. Lịch sử thanh toán không bị xóa hoặc ghi đè.',
        default => 'Số dư = doanh thu được hưởng + điều chỉnh hợp lệ − đã chi trả. Các khoản đang đối soát hoặc đã phân bổ không được chi trả trùng.',
    };
@endphp

@section('content')
    @if (session('status'))
        <p role="status" class="mb-6 rounded-xl bg-success-bg px-5 py-3.5 text-sm font-medium text-success">
            {{ session('status') }}
        </p>
    @endif

    {{-- 1. Thanh lọc (Thời gian · Khóa học · Trạng thái) giống thiết kế Learnova Studio --}}
    <form
        method="GET"
        action="{{ route('instructor.payouts.index') }}"
        aria-label="Lọc lịch sử doanh thu và chi trả"
        class="mb-6 grid grid-cols-1 gap-3 md:grid-cols-12"
    >
        <input type="hidden" name="tab" value="{{ $activeTab }}">

        <div class="grid grid-cols-2 gap-2 md:col-span-4">
            <label class="flex flex-col">
                <span class="sr-only">Từ ngày</span>
                <input
                    type="date"
                    name="start_date"
                    value="{{ $filters['start_date'] ?? '' }}"
                    aria-label="Từ ngày"
                    class="min-h-11 rounded-xl border border-line bg-surface px-3 text-[13px] font-medium text-ink focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                >
            </label>
            <label class="flex flex-col">
                <span class="sr-only">Đến ngày</span>
                <input
                    type="date"
                    name="end_date"
                    value="{{ $filters['end_date'] ?? '' }}"
                    aria-label="Đến ngày"
                    class="min-h-11 rounded-xl border border-line bg-surface px-3 text-[13px] font-medium text-ink focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                >
            </label>
        </div>

        <div class="md:col-span-4">
            <label for="revenue-course-filter" class="sr-only">Khóa học</label>
            <select
                id="revenue-course-filter"
                name="course_id"
                onchange="this.form.requestSubmit()"
                class="min-h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-[13px] font-medium text-ink focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
            >
                <option value="">Tất cả khóa học</option>
                @foreach ($courses as $course)
                    <option value="{{ $course->id }}" @selected($filters['course_id'] === $course->id)>
                        {{ $course->title }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center gap-2 md:col-span-4">
            <label for="revenue-status-filter" class="sr-only">Trạng thái</label>
            <select
                id="revenue-status-filter"
                name="status"
                onchange="this.form.requestSubmit()"
                class="min-h-11 min-w-0 flex-1 rounded-xl border border-line bg-surface px-3.5 text-[13px] font-medium text-ink focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
            >
                <option value="">Tất cả trạng thái</option>
                @foreach ($statusOptions as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>

            <button
                type="submit"
                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-brand px-4 text-[13px] font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                Lọc
            </button>

            @if ($hasAnyFilter)
                <a
                    href="{{ route('instructor.payouts.index', ['tab' => $activeTab]) }}"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl border border-line bg-surface px-3 text-[13px] font-medium text-muted transition-colors hover:bg-canvas hover:text-ink"
                >
                    Xóa
                </a>
            @endif
        </div>
    </form>

    {{-- 2. Khối Hero số dư (nền navy đậm) + thẻ Điều kiện chi trả (nền trắng) giống instructor-18-payouts.png --}}
    <div class="mb-5 grid grid-cols-1 gap-5 lg:grid-cols-12">
        <section
            aria-label="Số dư còn chờ chi trả"
            class="rounded-2xl bg-ink p-6 text-white lg:col-span-8"
        >
            @if ($overview['requires_review'])
                <p class="text-xs font-semibold tracking-wider text-white/70 uppercase">
                    Số dư giảng viên
                </p>
                <p class="mt-2 font-heading text-3xl font-bold tracking-tight">
                    Đang kiểm tra
                </p>
                <p class="mt-2 text-sm text-white/80">
                    Dữ liệu số dư cần được kiểm tra. Vui lòng liên hệ quản trị viên.
                </p>
            @else
                <p class="text-xs font-semibold tracking-wider text-white/70 uppercase">
                    Số tiền còn chờ chi trả
                </p>
                <p class="mt-2 font-heading text-4xl font-bold tracking-tight">
                    {{ $overview['remaining'] }}
                </p>
                <p class="mt-2 text-sm text-white/75">
                    @if ($overview['demo_wallet_code'] !== null)
                        Ví demo {{ $overview['demo_wallet_code'] }} · Số dư mô phỏng {{ $overview['demo_wallet_balance'] }}
                    @else
                        Bao gồm khoản đủ điều kiện và khoản đang chờ đối soát hoặc xử lý.
                    @endif
                </p>

                <div class="mt-6 grid grid-cols-1 gap-4 border-t border-white/15 pt-5 sm:grid-cols-3">
                    <div>
                        <p class="text-[11px] font-semibold tracking-wider text-white/65 uppercase">Đủ điều kiện</p>
                        <p class="mt-1 font-heading text-lg font-bold text-white">{{ $overview['available'] }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold tracking-wider text-white/65 uppercase">Đang xử lý</p>
                        <p class="mt-1 font-heading text-lg font-bold text-white">{{ $overview['pending_payout'] }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold tracking-wider text-white/65 uppercase">Đã chi trả</p>
                        <p class="mt-1 font-heading text-lg font-bold text-white">{{ $overview['paid'] }}</p>
                    </div>
                </div>
            @endif
        </section>

        <section
            aria-label="Điều kiện chi trả"
            class="flex flex-col justify-between rounded-2xl border border-line bg-surface p-6 lg:col-span-4"
        >
            <div>
                <h2 class="font-heading text-lg font-bold text-ink">Điều kiện chi trả</h2>
                <ul class="mt-3 flex flex-col gap-2 text-[13px] leading-5 text-ink">
                    <li class="flex items-start gap-2">
                        @if ($overview['payouts_blocked'] || ! $overview['can_receive_payouts'])
                            <span class="text-warning" aria-hidden="true">!</span>
                            <span>Tài khoản đang bị hạn chế chi trả</span>
                        @else
                            <span class="text-success" aria-hidden="true">✓</span>
                            <span>Trạng thái chi trả đang hoạt động</span>
                        @endif
                    </li>
                    <li class="flex items-start gap-2">
                        @if ($overview['demo_wallet_code'] !== null)
                            <span class="text-success" aria-hidden="true">✓</span>
                            <span>Ví demo đã kích hoạt</span>
                        @else
                            <span class="{{ $hasSavedAccount ? 'text-success' : 'text-warning' }}" aria-hidden="true">{{ $hasSavedAccount ? '✓' : '!' }}</span>
                            <span>{{ $hasSavedAccount ? 'Tài khoản nhận tiền đã thiết lập' : 'Chưa thiết lập tài khoản nhận tiền' }}</span>
                        @endif
                    </li>
                    <li class="flex items-start gap-2">
                        <span class="text-success" aria-hidden="true">✓</span>
                        <span>Không phân bổ trùng giao dịch</span>
                    </li>
                </ul>

                @if ($hasSavedAccount)
                    <div class="mt-4 border-t border-line pt-3 text-xs leading-5 text-muted">
                        <p class="font-medium text-ink">
                            {{ $savedBank }} · {{ $savedHolder }} · •••• {{ substr((string) $savedNumber, -4) }}
                        </p>
                        <p class="mt-0.5">Tổng tiền được hưởng: {{ $overview['earned'] }}</p>
                    </div>
                @endif
            </div>

            <div class="mt-4 flex flex-col gap-3">
                @if ($overview['sandbox'])
                    <p class="text-xs leading-5 text-muted">Số dư thử nghiệm. Mọi khoản chi trả tại đây đều là giao dịch mô phỏng.</p>
                    @if ($overview['can_receive_payouts'] && $overview['demo_wallet_code'] === null)
                        <form method="post" action="{{ route('instructor.demo-wallet.activate') }}">
                            @csrf
                            <input type="hidden" name="return_to" value="payouts">
                            <button type="submit" class="learnova-primary w-full">Kích hoạt ví demo</button>
                        </form>
                    @endif
                @endif
                @if ($overview['can_receive_payouts'])
                    <a
                        href="{{ route('instructor.courses.index') }}#instructor-revenue-heading"
                        class="inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-tint hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        {{ $hasSavedAccount ? 'Cập nhật tài khoản nhận tiền' : 'Thiết lập tài khoản nhận tiền' }}
                    </a>
                @endif
            </div>
        </section>
    </div>

    {{-- 3. Thanh ghi chú nền tím nhạt giống thiết kế --}}
    <p class="mb-6 rounded-xl bg-tint px-4 py-3 text-xs leading-5 font-medium text-brand">
        {{ $infoBannerText }}
    </p>

    {{-- 4. 3 Tab chuyển bảng (Lịch sử chia doanh thu · Lịch sử chi trả · Hoàn tiền & điều chỉnh) --}}
    <nav aria-label="Phân loại lịch sử tài chính" class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        @foreach ($tabs as $tab)
            @php
                $isActive = $activeTab === $tab['key'];
            @endphp
            <a
                href="{{ $tab['href'] }}"
                @if ($isActive) aria-current="page" @endif
                class="inline-flex min-h-12 items-center justify-center rounded-xl px-5 py-3 text-[13px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $isActive ? 'bg-brand font-semibold text-white' : 'border border-line bg-surface font-medium text-ink hover:bg-canvas' }}"
            >
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>

    {{-- 5. Nội dung bảng theo tab đang chọn --}}
    <section class="overflow-hidden rounded-2xl border border-line bg-surface">
        @if ($activeTab === 'allocations')
            @if ($allocations->isEmpty())
                <div class="px-6 py-14 text-center">
                    <p class="font-heading text-base font-semibold text-ink">Chưa có khoản doanh thu được chia.</p>
                    <p class="mt-1.5 text-sm text-muted">
                        Khi học viên thanh toán khóa học thành công, các khoản chia doanh thu sẽ xuất hiện tại đây.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="border-b border-line bg-canvas text-[11px] font-semibold tracking-wider text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3.5">Giao dịch / Đơn</th>
                                <th scope="col" class="px-5 py-3.5">Khóa học</th>
                                <th scope="col" class="px-5 py-3.5">Thời điểm</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Căn cứ chia</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Tỷ lệ</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Được hưởng</th>
                                <th scope="col" class="px-5 py-3.5">Chi trả</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($allocations as $allocation)
                                @php
                                    $splitBase = (string) BigDecimal::of($allocation->basis_amount)->minus($allocation->fee_before_split);
                                    $rateLabel = rtrim(rtrim(number_format((float) $allocation->instructor_rate * 100, 4, ',', '.'), '0'), ',').'%';
                                    $feeRuleLabel = RevenuePolicy::FEE_RULES[$allocation->policy?->fee_rule ?? ''] ?? null;
                                    $earned = BigDecimal::of($allocation->instructor_amount)->plus($allocation->effective_delta ?? 0);
                                    $paid = BigDecimal::of($allocation->paid_amount ?? 0);
                                    $statusState = match (true) {
                                        $allocation->disputed_at !== null => ['label' => 'Đang tranh chấp', 'class' => 'bg-danger-bg text-danger'],
                                        $allocation->payment?->reconciliation_status === 'required' => ['label' => 'Chờ đối soát', 'class' => 'bg-warning-bg text-warning'],
                                        (int) ($allocation->pending_amount ?? 0) > 0 => ['label' => 'Chờ chi trả', 'class' => 'bg-warning-bg text-warning'],
                                        $paid->isPositive() && $paid->isLessThan($earned) => ['label' => 'Đã chi một phần', 'class' => 'bg-tint text-brand'],
                                        $paid->isPositive() => ['label' => 'Đã chi trả', 'class' => 'bg-success-bg text-success'],
                                        $allocation->eligible_at->lte(now()) => ['label' => 'Qua thời gian chờ', 'class' => 'bg-canvas text-ink border border-line'],
                                        default => ['label' => 'Chờ đối soát', 'class' => 'bg-warning-bg text-warning'],
                                    };
                                @endphp
                                <tr class="transition-colors hover:bg-canvas/50">
                                    <td class="px-5 py-4 align-top">
                                        <p class="font-semibold text-brand">
                                            {{ $allocation->payment?->provider_transaction_id ?: '—' }}
                                        </p>
                                        <p class="mt-0.5 text-xs text-muted">
                                            {{ $allocation->payment?->order?->order_number ?: '—' }}
                                        </p>
                                    </td>
                                    <td class="px-5 py-4 align-top">
                                        <p class="font-medium text-ink">
                                            {{ $allocation->payment?->order?->course_title ?: '—' }}
                                        </p>
                                        @if ($feeRuleLabel)
                                            <p class="mt-0.5 text-xs text-muted">{{ $feeRuleLabel }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 align-top whitespace-nowrap text-muted">
                                        <p>{{ $allocation->recognized_at->timezone($timezone)->format('d/m/Y') }}</p>
                                        <p class="mt-0.5 text-xs">{{ $allocation->recognized_at->timezone($timezone)->format('H:i') }}</p>
                                    </td>
                                    <td class="px-5 py-4 text-right align-top whitespace-nowrap font-medium text-ink">
                                        {{ $formatter->formatAmount($splitBase) }}
                                    </td>
                                    <td class="px-5 py-4 text-right align-top whitespace-nowrap text-muted">
                                        {{ $rateLabel }}
                                    </td>
                                    <td class="px-5 py-4 text-right align-top whitespace-nowrap font-semibold text-ink">
                                        {{ $formatter->formatAmount((string) $allocation->instructor_amount) }}
                                    </td>
                                    <td class="px-5 py-4 align-top whitespace-nowrap">
                                        <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $statusState['class'] }}">
                                            {{ $statusState['label'] }}
                                        </span>
                                        @if ($paid->isPositive())
                                            <p class="mt-1 text-xs text-muted">Đã chi {{ $formatter->formatAmount((string) $paid) }}</p>
                                        @endif
                                        @if ($allocation->pending_amount !== null)
                                            <p class="mt-1 text-xs text-muted">Đang giữ {{ $formatter->formatAmount($allocation->pending_amount) }}</p>
                                        @endif
                                        @if ($allocation->eligible_at->isFuture())
                                            <p class="mt-1 text-xs text-muted">Hết hạn chờ {{ $allocation->eligible_at->timezone($timezone)->format('H:i d/m/Y') }}</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($allocations->hasPages())
                    <div class="border-t border-line px-5 py-4">
                        {{ $allocations->links() }}
                    </div>
                @endif
            @endif
        @elseif ($activeTab === 'payouts')
            @if ($payouts->isEmpty())
                <div class="px-6 py-14 text-center">
                    <p class="font-heading text-base font-semibold text-ink">Chưa có lệnh chi trả.</p>
                    <p class="mt-1.5 text-sm text-muted">
                        Các đợt chi trả doanh thu từ quản trị viên sẽ được liệt kê đầy đủ tại đây.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead class="border-b border-line bg-canvas text-[11px] font-semibold tracking-wider text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3.5">Đợt chi trả</th>
                                <th scope="col" class="px-5 py-3.5">Ngày chuyển</th>
                                <th scope="col" class="px-5 py-3.5">Phân bổ</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Số tiền</th>
                                <th scope="col" class="px-5 py-3.5">Trạng thái</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($payouts as $payout)
                                @php
                                    $statusLabel = Payout::STATUS_LABELS[$payout->status] ?? $payout->status;
                                    $statusClass = match ($payout->status) {
                                        'succeeded' => 'bg-success-bg text-success',
                                        'failed', 'cancelled' => 'bg-danger-bg text-danger',
                                        default => 'bg-warning-bg text-warning',
                                    };
                                    $displayAmount = $filters['course_id'] !== null && $payout->course_amount !== null
                                        ? (string) $payout->course_amount
                                        : (string) $payout->amount;
                                    $dateDisplay = ($payout->paid_at ?? $payout->created_at)?->timezone($timezone)->format('d/m/Y');
                                @endphp
                                <tr class="transition-colors hover:bg-canvas/50">
                                    <td class="px-5 py-4 align-middle">
                                        <p class="font-semibold text-ink">{{ $payout->payout_number }}</p>
                                        @if (filled($payout->external_reference))
                                            <p class="mt-0.5 text-xs text-muted">Ref: {{ $payout->external_reference }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 align-middle whitespace-nowrap text-muted">
                                        {{ $dateDisplay ?? '—' }}
                                    </td>
                                    <td class="px-5 py-4 align-middle whitespace-nowrap text-muted">
                                        {{ $payout->matched_items_count }} giao dịch
                                    </td>
                                    <td class="px-5 py-4 text-right align-middle whitespace-nowrap font-semibold text-ink">
                                        {{ $formatter->formatAmount($displayAmount) }}
                                    </td>
                                    <td class="px-5 py-4 align-middle whitespace-nowrap">
                                        <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $statusClass }}">
                                            {{ $statusLabel }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-right align-middle whitespace-nowrap">
                                        <button
                                            type="button"
                                            data-payout-detail-open="payout-detail-{{ $payout->id }}"
                                            class="inline-flex min-h-9 items-center justify-center rounded-lg border border-line bg-surface px-3.5 text-xs font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                        >
                                            Chi tiết
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($payouts->hasPages())
                    <div class="border-t border-line px-5 py-4">
                        {{ $payouts->links() }}
                    </div>
                @endif

                {{-- Modals chi tiết đợt chi trả giống instructor-19c-payout-detail.png --}}
                @foreach ($payouts as $payout)
                    @php
                        $dest = is_array($payout->destination_snapshot) ? $payout->destination_snapshot : [];
                        $destBank = $dest['bank_name'] ?? null;
                        $destNumber = $dest['account_number'] ?? null;
                        $destHolder = $dest['account_holder'] ?? null;
                        $destWallet = $dest['wallet_code'] ?? null;
                        $statusLabel = Payout::STATUS_LABELS[$payout->status] ?? $payout->status;
                    @endphp
                    <dialog
                        id="payout-detail-{{ $payout->id }}"
                        aria-labelledby="payout-detail-title-{{ $payout->id }}"
                        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-ink/50"
                    >
                        <div class="p-6">
                            <h3 id="payout-detail-title-{{ $payout->id }}" class="font-heading text-heading-3 text-ink">
                                Chi tiết đợt chi trả
                            </h3>

                            <div class="mt-4 rounded-xl bg-success-bg px-4 py-3.5 text-xs leading-5 text-success">
                                <p class="font-semibold">
                                    {{ $payout->payout_number }}
                                    @if ($payout->paid_at)
                                        · Đã chuyển ngày {{ $payout->paid_at->timezone($timezone)->format('d/m/Y') }}
                                    @endif
                                    @if (filled($destBank) && filled($destNumber))
                                        · {{ $destBank }} •••• {{ substr((string) $destNumber, -4) }}
                                    @elseif (filled($destWallet))
                                        · Ví demo {{ $destWallet }}
                                    @endif
                                </p>
                                <p class="mt-1">
                                    Số tiền: {{ $formatter->formatAmount((string) $payout->amount) }} · {{ $payout->matched_items_count }} giao dịch đã phân bổ duy nhất.
                                </p>
                            </div>

                            <dl class="mt-4 flex flex-col gap-2 text-sm text-ink">
                                @if (filled($destHolder))
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Người nhận</dt>
                                        <dd class="font-medium">{{ $destHolder }}</dd>
                                    </div>
                                @endif
                                <div class="flex justify-between gap-4">
                                    <dt class="text-muted">Trạng thái</dt>
                                    <dd class="font-medium">{{ $statusLabel }}</dd>
                                </div>
                                @if (filled($payout->external_reference))
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Mã tham chiếu</dt>
                                        <dd class="font-medium">{{ $payout->external_reference }}</dd>
                                    </div>
                                @endif
                                @if ($payout->creator)
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Người tạo lệnh</dt>
                                        <dd class="font-medium">{{ $payout->creator->name }}</dd>
                                    </div>
                                @endif
                                @if ($payout->confirmer && $payout->confirmed_at)
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Xác nhận</dt>
                                        <dd class="font-medium">
                                            {{ $payout->confirmer->name }} ({{ $payout->confirmed_at->timezone($timezone)->format('d/m/Y H:i') }})
                                        </dd>
                                    </div>
                                @endif
                                @if (filled($payout->failure_reason))
                                    <div class="rounded-lg bg-danger-bg px-3 py-2 text-xs text-danger">
                                        <span class="font-semibold">Lý do hủy / thất bại:</span> {{ $payout->failure_reason }}
                                    </div>
                                @endif
                            </dl>

                            @if ($payout->items->isNotEmpty())
                                <div class="mt-4 border-t border-line pt-4">
                                    <p class="mb-2 text-xs font-semibold tracking-wider text-muted uppercase">
                                        Giao dịch trong đợt chi trả
                                    </p>
                                    <ul class="flex max-h-48 flex-col gap-2 overflow-y-auto text-xs">
                                        @foreach ($payout->items as $item)
                                            <li class="flex items-center justify-between gap-3 rounded-lg bg-canvas px-3 py-2">
                                                <div class="min-w-0">
                                                    <p class="truncate font-semibold text-ink">
                                                        {{ $item->allocation?->payment?->order?->course_title ?? 'Giao dịch #'.$item->id }}
                                                    </p>
                                                    <p class="text-muted">
                                                        {{ $item->allocation?->payment?->provider_transaction_id ?? $item->allocation?->payment?->order?->order_number ?? '—' }}
                                                    </p>
                                                </div>
                                                <span class="shrink-0 font-semibold text-ink">
                                                    {{ $formatter->formatAmount((string) $item->amount) }}
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                                @if (filled($payout->evidence_key))
                                    <a
                                        href="{{ route('instructor.payouts.evidence.download', $payout) }}"
                                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-canvas"
                                    >
                                        Tải ảnh biên nhận
                                    </a>
                                @endif
                                <button
                                    type="button"
                                    data-payout-detail-close
                                    class="learnova-primary"
                                >
                                    Đóng chi tiết
                                </button>
                            </div>
                        </div>
                    </dialog>
                @endforeach
            @endif
        @else
            @if ($adjustments->isEmpty())
                <div class="px-6 py-14 text-center">
                    <p class="font-heading text-base font-semibold text-ink">Chưa có bút toán hoàn tiền hoặc điều chỉnh.</p>
                    <p class="mt-1.5 text-sm text-muted">
                        Các bút toán hoàn tiền hoặc điều chỉnh đối soát (nếu phát sinh) sẽ hiển thị tại đây.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead class="border-b border-line bg-canvas text-[11px] font-semibold tracking-wider text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3.5">Loại bút toán</th>
                                <th scope="col" class="px-5 py-3.5">Giao dịch gốc</th>
                                <th scope="col" class="px-5 py-3.5">Thời điểm</th>
                                <th scope="col" class="px-5 py-3.5">Lý do</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Điều chỉnh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($adjustments as $adjustment)
                                @php
                                    $kindLabel = match ($adjustment->kind) {
                                        'manual' => 'Điều chỉnh thủ công',
                                        'reversal' => 'Đảo điều chỉnh',
                                        'gateway_fee_confirmation' => 'Xác nhận phí cổng',
                                        default => 'Điều chỉnh khác',
                                    };
                                    $deltaVal = (float) $adjustment->instructor_delta;
                                    $deltaFormatted = ($deltaVal > 0 ? '+' : '').number_format($deltaVal, 0, ',', '.').' ₫';
                                    $isEffective = $adjustment->effective_at->lte(now());
                                @endphp
                                <tr class="transition-colors hover:bg-canvas/50">
                                    <td class="px-5 py-4 align-top">
                                        <p class="font-semibold text-ink">{{ $kindLabel }}</p>
                                        <span class="mt-1 inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $isEffective ? 'bg-success-bg text-success' : 'bg-warning-bg text-warning' }}">
                                            {{ $isEffective ? 'Đã áp dụng' : 'Chờ hiệu lực' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 align-top">
                                        <p class="font-medium text-brand">
                                            {{ $adjustment->allocation?->payment?->provider_transaction_id ?: '—' }}
                                        </p>
                                        <p class="mt-0.5 text-xs text-muted">
                                            {{ $adjustment->allocation?->payment?->order?->course_title ?: '—' }}
                                        </p>
                                    </td>
                                    <td class="px-5 py-4 align-top whitespace-nowrap text-muted">
                                        {{ $adjustment->effective_at->timezone($timezone)->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="px-5 py-4 align-top text-ink">
                                        {{ $adjustment->reason }}
                                    </td>
                                    <td class="px-5 py-4 text-right align-top whitespace-nowrap font-semibold {{ $deltaVal < 0 ? 'text-danger' : 'text-success' }}">
                                        {{ $deltaFormatted }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($adjustments->hasPages())
                    <div class="border-t border-line px-5 py-4">
                        {{ $adjustments->links() }}
                    </div>
                @endif
            @endif
        @endif
    </section>

    <script>
        (() => {
            document.querySelectorAll('[data-payout-detail-open]').forEach((button) => {
                button.addEventListener('click', () => {
                    const modal = document.getElementById(button.dataset.payoutDetailOpen);
                    if (!modal) {
                        return;
                    }
                    if (typeof modal.showModal === 'function') {
                        modal.showModal();
                    } else {
                        modal.setAttribute('open', 'open');
                    }
                });
            });

            document.querySelectorAll('dialog[id^="payout-detail-"]').forEach((modal) => {
                modal.querySelectorAll('[data-payout-detail-close]').forEach((btn) => {
                    btn.addEventListener('click', () => modal.close());
                });
                modal.addEventListener('click', (event) => {
                    if (event.target === modal) {
                        modal.close();
                    }
                });
            });
        })();
    </script>
@endsection
