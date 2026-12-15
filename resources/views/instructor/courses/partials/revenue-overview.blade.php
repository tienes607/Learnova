@php
    $payoutErrors = $errors->getBag('payoutAccount');
    $payoutAccount = $revenueOverview['payout_account'] ?? [];
    $savedBank = $payoutAccount['bank_name'] ?? null;
    $savedNumber = $payoutAccount['account_number'] ?? null;
    $savedHolder = $payoutAccount['account_holder'] ?? null;
    $hasSavedAccount = filled($savedBank) && filled($savedNumber);
    $hasCashFlowRoute = \Illuminate\Support\Facades\Route::has('instructor.payouts.index');
@endphp

<section
    aria-labelledby="instructor-revenue-heading"
    class="mb-8 rounded-panel border border-line bg-surface p-5 sm:p-6"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h2 id="instructor-revenue-heading" class="font-heading text-heading-3 text-ink">
                Số dư &amp; doanh thu
            </h2>
            <p class="mt-1 text-[13px] leading-5 text-muted">
                @if ($revenueOverview['demo_wallet_code'] !== null)
                    Ví demo {{ $revenueOverview['demo_wallet_code'] }} · Số dư mô phỏng {{ $revenueOverview['demo_wallet_balance'] }}
                @else
                    Theo dõi khoản doanh thu được chia, số tiền đã chi trả và số dư đủ điều kiện chi trả.
                @endif
            </p>
            @if ($hasSavedAccount)
                <p class="mt-2 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-canvas px-3 py-1 text-xs font-medium text-ink">
                    <span class="text-muted">Tài khoản nhận tiền:</span>
                    <span>{{ $savedBank }} · ••••{{ substr((string) $savedNumber, -4) }}</span>
                    @if (filled($savedHolder))
                        <span class="text-muted">({{ $savedHolder }})</span>
                    @endif
                </p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if ($revenueOverview['can_activate_demo_wallet'])
                <form method="POST" action="{{ route('instructor.demo-wallet.activate') }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 py-2.5 text-[13px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        Kích hoạt ví demo
                    </button>
                </form>
            @endif

            @if ($revenueOverview['can_receive_payouts'])
                <button
                    type="button"
                    data-payout-modal-open
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-brand/25 bg-tint px-4 py-2.5 text-[13px] font-semibold text-brand transition-colors hover:bg-brand hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Tài khoản nhận tiền
                </button>
            @endif

            @if ($hasCashFlowRoute)
                <a
                    href="{{ route('instructor.payouts.index', ['tab' => 'payouts']) }}"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-line bg-surface px-4 py-2.5 text-[13px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <span>Lịch sử chi trả</span>
                    <span aria-hidden="true">→</span>
                </a>
            @endif
        </div>
    </div>

    <div class="mt-5">
        <p class="mb-3 text-xs font-semibold tracking-wider text-muted uppercase">
            Tổng quan thu nhập
        </p>

        @if ($revenueOverview['requires_review'])
            <div role="status" class="rounded-xl border border-warning/25 bg-warning-bg p-4">
                <p class="text-xs font-medium text-warning">Số dư giảng viên</p>
                <p class="mt-1 font-heading text-xl font-bold text-ink">Đang kiểm tra</p>
                <p class="mt-1 text-xs leading-5 text-warning">
                    Dữ liệu số dư cần được kiểm tra. Vui lòng liên hệ quản trị viên.
                </p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-line bg-canvas p-4">
                    <p class="text-xs font-medium text-muted">Tiền được hưởng</p>
                    <p class="mt-1.5 font-heading text-2xl font-bold tracking-tight text-ink">
                        {{ $revenueOverview['earned'] }}
                    </p>
                    <p class="mt-1.5 text-xs leading-5 text-brand">
                        Khoản phân chia và điều chỉnh đã có hiệu lực
                    </p>
                </article>

                <article class="rounded-xl border border-line bg-canvas p-4">
                    <p class="text-xs font-medium text-muted">Đã thanh toán</p>
                    <p class="mt-1.5 font-heading text-2xl font-bold tracking-tight text-ink">
                        {{ $revenueOverview['paid'] }}
                    </p>
                    <p class="mt-1.5 text-xs leading-5 text-success">
                        Tổng các lệnh chi trả thành công
                    </p>
                </article>

                <article class="rounded-xl border border-line bg-canvas p-4">
                    <p class="text-xs font-medium text-muted">Số tiền khả dụng</p>
                    <p class="mt-1.5 font-heading text-2xl font-bold tracking-tight text-ink">
                        {{ $revenueOverview['available'] }}
                    </p>
                    <p class="mt-1.5 text-xs leading-5 {{ $revenueOverview['payouts_blocked'] ? 'text-warning' : 'text-muted' }}">
                        {{ $revenueOverview['payouts_blocked']
                            ? 'Tài khoản của bạn đang bị hạn chế chi trả.'
                            : 'Đã loại các khoản chưa đến hạn, tranh chấp, đã chi và đang xử lý.' }}
                    </p>
                </article>

                <article class="rounded-xl border border-line bg-canvas p-4">
                    <p class="text-xs font-medium text-muted">Lệnh chi trả đang xử lý</p>
                    <p class="mt-1.5 font-heading text-2xl font-bold tracking-tight text-ink">
                        {{ $revenueOverview['pending_payout'] }}
                    </p>
                    <p class="mt-1.5 text-xs leading-5 text-warning">
                        Các lệnh đang chờ hoặc đang được xử lý
                    </p>
                </article>
            </div>
        @endif
    </div>
</section>

@if ($revenueOverview['can_receive_payouts'])
    <dialog
        id="payout-account-modal"
        aria-labelledby="payout-account-modal-title"
        data-open-on-load="{{ $payoutErrors->any() ? 'true' : 'false' }}"
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-ink/50"
    >
        <form method="POST" action="{{ route('instructor.payout-account.update') }}" class="p-6">
            @csrf
            @method('PUT')

            <div class="flex items-start justify-between gap-4">
                <div>
                    <h3 id="payout-account-modal-title" class="font-heading text-heading-3 text-ink">
                        Tài khoản nhận tiền
                    </h3>
                    <p class="mt-1 text-[13px] leading-5 text-muted">
                        Tài khoản này sẽ nhận tiền cho các lệnh chi trả được tạo sau khi lưu.
                    </p>
                </div>

                <button
                    type="button"
                    data-payout-modal-close
                    aria-label="Đóng cửa sổ"
                    class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-muted transition-colors hover:bg-canvas hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <svg class="size-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        <path d="M5 5L15 15M15 5L5 15" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <div class="mt-5 flex flex-col gap-4">
                <div>
                    <label for="payout-bank-name" class="block text-sm font-semibold text-ink">
                        Ngân hàng nhận <span class="text-danger">*</span>
                    </label>
                    <input
                        id="payout-bank-name"
                        type="text"
                        name="bank_name"
                        value="{{ old('bank_name', $savedBank ?? '') }}"
                        maxlength="100"
                        required
                        aria-invalid="{{ $payoutErrors->has('bank_name') ? 'true' : 'false' }}"
                        placeholder="Ví dụ: Vietcombank, ACB, Techcombank..."
                        class="learnova-control mt-1.5"
                    >
                    @if ($payoutErrors->has('bank_name'))
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $payoutErrors->first('bank_name') }}</p>
                    @endif
                </div>

                <div>
                    <label for="payout-account-number" class="block text-sm font-semibold text-ink">
                        Số tài khoản nhận <span class="text-danger">*</span>
                    </label>
                    <input
                        id="payout-account-number"
                        type="text"
                        inputmode="numeric"
                        name="account_number"
                        value="{{ old('account_number', $savedNumber ?? '') }}"
                        maxlength="100"
                        required
                        aria-invalid="{{ $payoutErrors->has('account_number') ? 'true' : 'false' }}"
                        placeholder="Chỉ nhập chữ số"
                        class="learnova-control mt-1.5"
                    >
                    @if ($payoutErrors->has('account_number'))
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $payoutErrors->first('account_number') }}</p>
                    @endif
                </div>

                <div>
                    <label for="payout-account-holder" class="block text-sm font-semibold text-ink">
                        Tên chủ tài khoản theo ngân hàng <span class="text-danger">*</span>
                    </label>
                    <input
                        id="payout-account-holder"
                        type="text"
                        name="account_holder"
                        value="{{ old('account_holder', $savedHolder ?? '') }}"
                        maxlength="100"
                        required
                        aria-invalid="{{ $payoutErrors->has('account_holder') ? 'true' : 'false' }}"
                        placeholder="Ví dụ: NGUYEN VAN A"
                        class="learnova-control mt-1.5"
                    >
                    @if ($payoutErrors->has('account_holder'))
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $payoutErrors->first('account_holder') }}</p>
                    @endif
                </div>
            </div>

            <div class="mt-6 flex items-center justify-end gap-3 border-t border-line pt-4">
                <button
                    type="button"
                    data-payout-modal-close
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Hủy
                </button>
                <button type="submit" class="learnova-primary">
                    Lưu tài khoản
                </button>
            </div>
        </form>
    </dialog>

    <script>
        (() => {
            const modal = document.getElementById('payout-account-modal');
            if (!modal) {
                return;
            }

            document.querySelectorAll('[data-payout-modal-open]').forEach((button) => {
                button.addEventListener('click', () => {
                    if (typeof modal.showModal === 'function') {
                        modal.showModal();
                    } else {
                        modal.setAttribute('open', 'open');
                    }
                });
            });

            modal.querySelectorAll('[data-payout-modal-close]').forEach((button) => {
                button.addEventListener('click', () => modal.close());
            });

            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    modal.close();
                }
            });

            if (modal.dataset.openOnLoad === 'true') {
                if (typeof modal.showModal === 'function') {
                    modal.showModal();
                } else {
                    modal.setAttribute('open', 'open');
                }
            }
        })();
    </script>
@endif
