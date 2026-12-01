<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Thanh toán đơn {{ $order->order_number }} · Learnova</title>
</head>
<body>
    <main>
        <h1>Thanh toán MoMo</h1>
        <p>{{ $order->course_title }}</p>
        <dl>
            <dt>Mã đơn hàng</dt>
            <dd>{{ $order->order_number }}</dd>
            <dt>Số tiền</dt>
            <dd>{{ number_format($order->amount, 0, ',', '.') }} ₫</dd>
            <dt>Trạng thái đơn hàng</dt>
            <dd>{{ match ($order->status) {
                'paid' => 'Đã thanh toán',
                'expired' => 'Đã hết hạn',
                'cancelled' => 'Đã hủy',
                default => 'Chờ thanh toán',
            } }}</dd>
            <dt>Trạng thái giao dịch</dt>
            <dd>{{ $paymentStatus }}</dd>
        </dl>

        @error('payment')
            <p role="alert">{{ $message }}</p>
        @enderror

        @if ($canPay)
            <form method="post" action="{{ route('orders.payment.momo', ['order' => $order->order_number]) }}">
                @csrf
                <button type="submit">Thanh toán bằng MoMo</button>
            </form>
        @endif

        <p><a href="{{ route('orders.payment.show', ['order' => $order->order_number]) }}">Kiểm tra lại trạng thái</a></p>
    </main>
</body>
</html>
