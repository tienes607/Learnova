<!DOCTYPE html>
<html lang="vi">
<head>
    @include('partials.head', ['title' => 'Lịch sử mua hàng · Learnova'])
</head>
<body class="bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
    <main class="mx-auto max-w-4xl px-4 py-8 sm:px-8 sm:py-12">
        <h1 class="text-3xl font-semibold tracking-tight">Lịch sử mua hàng</h1>
        <p class="mt-2 text-zinc-600 dark:text-zinc-400">Danh sách lịch sử mua hàng của bạn.</p>

        @if ($orders === null)
            <p role="alert" class="mt-8">Chưa thể tải lịch sử mua hàng. Vui lòng thử lại sau.</p>
        @elseif ($orders->isEmpty())
            <p class="mt-8">{{ $orders->onFirstPage() ? 'Bạn chưa có đơn hàng nào.' : 'Trang này không có đơn hàng.' }}</p>
        @else
            <ul class="mt-8 divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
                @foreach ($orders as $order)
                    <li class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:p-6">
                        <div class="min-w-0">
                            <h2 class="text-lg font-semibold wrap-anywhere">{{ $order->course_title }}</h2>
                            <p class="mt-1 text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">Mã đơn {{ $order->order_number }}</p>
                            <p class="mt-1 text-sm">
                                Ngày đặt <time datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->format('d/m/Y H:i') }}</time>
                            </p>
                            <p class="mt-3 text-sm"><strong>{{ $order->statusLabel() }}</strong> · {{ $order->paymentStatusLabel() }}</p>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 sm:flex-col sm:items-end">
                            <p class="text-lg font-semibold tabular-nums">{{ number_format($order->amount, 0, ',', '.') }} ₫</p>
                            <a class="rounded text-sm font-medium underline underline-offset-4" href="{{ route('orders.payment.show', ['order' => $order->order_number]) }}">
                                Xem thanh toán MoMo<span class="sr-only"> cho đơn {{ $order->order_number }}</span>
                            </a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($orders?->hasPages())
            <nav aria-label="Phân trang lịch sử mua hàng" class="mt-6 flex gap-6 text-sm font-medium">
                @if ($orders->previousPageUrl())
                    <a href="{{ $orders->previousPageUrl() }}" rel="prev" class="underline underline-offset-4">Trang trước</a>
                @endif
                @if ($orders->nextPageUrl())
                    <a href="{{ $orders->nextPageUrl() }}" rel="next" class="ml-auto underline underline-offset-4">Trang sau</a>
                @endif
            </nav>
        @endif
    </main>
</body>
</html>
