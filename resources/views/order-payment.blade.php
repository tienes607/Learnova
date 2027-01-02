@extends('layouts.student', ['title' => 'Trạng thái thanh toán đơn '.$order->order_number])

@use('App\Models\Course')

@section('content')
    <section class="mx-auto flex w-full max-w-2xl flex-col gap-5 px-4 py-8 sm:px-6 sm:py-12"
        id="order-payment" data-status-url="{{ route('orders.payment.show', $order->order_number) }}"
        data-order="{{ $order->status }}" data-payment="{{ $paymentStatus }}" data-watch="{{ (int) $canCheck }}">
        <h1 class="font-heading text-heading-2">Trạng thái thanh toán</h1>
        @if (session('order_created'))
            <p role="status" class="rounded-panel bg-success-bg px-4 py-3 text-sm text-success">{{ session('order_created') }}</p>
        @endif

        <div class="flex flex-col gap-5 rounded-panel border border-line bg-surface p-5 sm:p-8">
            <div>
                <h2 class="font-heading text-heading-3 wrap-anywhere">{{ $order->course_title }}</h2>
                <p class="mt-1 text-sm wrap-anywhere text-muted">Mã đơn hàng {{ $order->order_number }}</p>
            </div>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 border-y border-line py-5 text-sm">
                <dt class="text-muted">Trạng thái đơn hàng</dt>
                <dd class="text-right font-semibold">{{ $order->statusLabel() }}</dd>
                <dt class="text-muted">Trạng thái giao dịch</dt>
                <dd class="text-right">{{ $paymentStatus }}</dd>
                @if ($order->status === 'pending')
                    <dt class="self-center text-muted">Thời gian còn lại</dt>
                    <dd class="text-right">
                        @php($seconds = max(0, (int) ceil(now()->diffInSeconds($order->expires_at, false))))
                        <span role="timer" data-seconds="{{ $seconds }}" class="inline-block rounded-lg bg-tint px-3 py-1 text-lg font-semibold text-brand tabular-nums">
                            {{ sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60) }}
                        </span>
                    </dd>
                    <dt class="text-muted">Hạn thanh toán</dt>
                    <dd class="text-right tabular-nums">
                        <time datetime="{{ $order->expires_at->toIso8601String() }}">
                            {{ $order->expires_at->setTimezone('Asia/Ho_Chi_Minh')->format('H:i:s d/m/Y') }} (GMT+7)
                        </time>
                    </dd>
                @endif
                @if ((int) $order->discount_amount > 0)
                    <dt class="text-muted">Giá niêm yết</dt>
                    <dd class="text-right tabular-nums">{{ Course::formatVnd($order->list_price) }}</dd>
                    <dt class="text-muted">Giảm giá</dt>
                    <dd class="text-right text-success tabular-nums">−{{ Course::formatVnd($order->discount_amount) }}</dd>
                @endif
            </dl>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="font-semibold">Số tiền</span>
                <strong class="font-heading text-heading-2 text-brand tabular-nums">{{ Course::formatVnd($order->amount) }}</strong>
            </div>

            @if ($hasLearningAccess)
                <p role="status" class="rounded-panel bg-success-bg px-4 py-3 text-sm text-success">Bạn đã có quyền học khóa học này.</p>
                @if ($order->course !== null)
                    <a class="learnova-primary" href="{{ route('learning.show', $order->course) }}">Vào học ngay</a>
                @endif
            @endif

            @error('payment')
                <p role="alert" class="text-sm text-danger">{{ $message }}</p>
            @enderror
            @if ($failureAdvice)
                <p role="status" class="rounded-panel bg-warning-bg px-4 py-3 text-sm text-warning">{{ $failureAdvice }}</p>
            @endif
            @if ($canCheck)
                <div role="status" class="rounded-panel bg-tint px-4 py-3 text-sm leading-6 text-ink">
                    {{ session('payment_check', 'Đang chờ VNPAY xác nhận. Nếu đã thanh toán, hãy kiểm tra kết quả trước khi tiếp tục.') }}
                    <span data-watch-message class="mt-1 block text-muted"></span>
                </div>
                <form method="post" action="{{ route('orders.payment.check', $order->order_number) }}">
                    @csrf
                    <button type="submit" class="learnova-primary w-full">Kiểm tra kết quả với VNPAY</button>
                </form>
            @endif
            @if ($canPay)
                @if ($sandbox)
                    <p class="text-sm text-muted">VNPAY Sandbox · Chỉ dùng thẻ thử nghiệm.</p>
                @endif
                <form method="post" action="{{ route('orders.payment.vnpay', ['order' => $order->order_number]) }}">
                    @csrf
                    @if ($canCheck)
                        <button type="submit" class="w-full rounded-lg border border-line px-4 py-3 text-sm font-semibold text-brand hover:bg-tint">Tiếp tục phiên VNPAY</button>
                    @else
                        <button type="submit" class="learnova-primary w-full">{{ $failureAdvice ? 'Thử lại với VNPAY' : 'Thanh toán bằng VNPAY' }}</button>
                    @endif
                </form>
            @elseif ((! $canCheck || ! $courseAvailable) && $order->status === 'pending' && ! $errors->has('payment'))
                <p role="status" class="rounded-panel bg-warning-bg px-4 py-3 text-sm text-warning">
                    @if (! $courseAvailable)
                        Khóa học đã ngừng mở bán. Nếu bạn đã thanh toán, hãy chờ xác minh giao dịch.
                    @elseif ($otherOrderNumber !== null)
                        Khóa học này đã có giao dịch ở đơn khác. Nếu bạn đã thanh toán, hãy chờ xác minh.
                        <a class="font-semibold underline underline-offset-2" href="{{ route('orders.payment.show', $otherOrderNumber) }}">Xem đơn có giao dịch</a>
                    @elseif (! $gatewayReady)
                        Cổng thanh toán VNPAY chưa sẵn sàng. Vui lòng thử lại sau.
                    @else
                        Hiện chưa thể thanh toán đơn này. Nếu đã thực hiện giao dịch, hãy chờ xác minh trước khi thanh toán lại.
                    @endif
                </p>
            @endif
        </div>
        <div class="flex flex-wrap justify-between gap-4 text-sm font-semibold text-brand">
            @unless ($canCheck)
                <a href="{{ route('orders.payment.show', ['order' => $order->order_number]) }}">Kiểm tra lại trạng thái</a>
            @endunless
            @can('viewPurchaseHistory', \App\Models\Order::class)
                <a href="{{ route('orders.index') }}">Lịch sử mua hàng</a>
            @endcan
        </div>
    </section>
@endsection
