@extends('layouts.student', [
    'title' => 'Lịch sử mua hàng',
    'activeNav' => 'orders',
])

@use('App\Models\Course')

@section('content')
    <section aria-labelledby="purchase-history-title" class="mx-auto flex w-full max-w-[1280px] flex-col gap-6 px-4 py-8 sm:gap-8 sm:px-6 sm:py-12 lg:px-8">
        <div class="flex flex-col gap-3">
            <x-navigation.breadcrumbs :items="[
                ['label' => 'Trang chủ', 'route' => 'home'],
                ['label' => 'Lịch sử mua hàng'],
            ]" />
            <header>
                <h1 id="purchase-history-title" class="font-heading text-heading-2 sm:text-heading-1">Lịch sử mua hàng</h1>
                <p class="mt-2 text-body text-muted">Danh sách lịch sử mua hàng của bạn.</p>
            </header>
        </div>

        @if ($orders === null)
            <div role="alert" class="rounded-panel border border-danger/20 bg-danger-bg p-5 sm:p-6">
                <h2 class="font-heading text-heading-3 text-danger">Chưa thể tải lịch sử mua hàng.</h2>
                <p class="mt-1 text-sm text-ink">Vui lòng thử lại sau.</p>
            </div>
        @elseif ($orders->isEmpty())
            <div class="flex flex-col items-center gap-4 rounded-feature border border-line bg-surface px-5 py-12 text-center sm:px-8 sm:py-16">
                @if ($orders->onFirstPage())
                    <h2 class="font-heading text-heading-3">Bạn chưa có đơn hàng nào.</h2>
                    <a class="learnova-primary" href="{{ route('catalog.index') }}">Khám phá khóa học</a>
                @else
                    <h2 class="font-heading text-heading-3">Trang này không có đơn hàng.</h2>
                    <a class="learnova-primary" href="{{ route('orders.index') }}">Về trang đầu</a>
                @endif
            </div>
        @else
            <ul role="list" class="flex flex-col gap-3">
                @foreach ($orders as $order)
                    @php
                        $orderStatus = $order->statusLabel();
                        $statusClasses = match ($orderStatus) {
                            'Đã thanh toán' => 'bg-success-bg text-success',
                            'Chờ thanh toán' => 'bg-warning-bg text-warning',
                            default => 'bg-canvas text-muted',
                        };
                    @endphp
                    <li class="grid grid-cols-[minmax(0,3fr)_minmax(0,2fr)] items-start gap-x-4 gap-y-4 rounded-panel border border-line bg-surface p-4 sm:p-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_minmax(0,1fr)_auto] lg:items-center lg:gap-x-6">
                        <div class="col-span-2 min-w-0 border-b border-line pb-4 lg:col-span-1 lg:border-b-0 lg:pb-0">
                            <h2 class="font-heading text-heading-3 wrap-anywhere">{{ $order->course_title }}</h2>
                            <p class="mt-1 text-sm wrap-anywhere text-muted">Mã đơn {{ $order->order_number }}</p>
                            <p class="mt-1 text-sm text-muted">
                                Ngày đặt <time class="tabular-nums" datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->format('d/m/Y H:i') }}</time>
                            </p>
                        </div>
                        <div class="flex min-w-0 flex-col items-start gap-1.5">
                            <p class="sr-only">Trạng thái đơn hàng</p>
                            <span class="inline-flex max-w-full rounded-pill px-3 py-1 text-caption {{ $statusClasses }}">{{ $orderStatus }}</span>
                            <p class="text-sm wrap-anywhere text-muted">{{ $order->paymentStatusLabel() }}</p>
                        </div>
                        <div class="min-w-0 text-right">
                            <p class="text-caption text-muted">Tổng tiền</p>
                            <p class="mt-1 font-heading text-lg font-bold wrap-anywhere text-ink tabular-nums">{{ Course::formatVnd($order->amount) }}</p>
                        </div>
                        <a
                            class="col-span-2 inline-flex min-h-11 items-center justify-center rounded-lg border border-line px-4 text-sm font-semibold text-brand transition-colors hover:border-brand hover:bg-tint focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand lg:col-span-1"
                            href="{{ route('orders.payment.show', ['order' => $order->order_number]) }}"
                        >
                            Xem chi tiết<span class="sr-only"> đơn {{ $order->order_number }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($orders?->hasPages())
            <nav aria-label="Phân trang lịch sử mua hàng" class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:gap-4">
                @if ($orders->previousPageUrl())
                    <a href="{{ $orders->previousPageUrl() }}" rel="prev" class="col-start-1 row-start-1 inline-flex min-h-11 items-center justify-self-start rounded-lg border border-line bg-surface px-3 text-sm font-semibold text-brand hover:bg-tint focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Trang trước</a>
                @endif
                <span aria-current="page" class="col-start-2 row-start-1 text-sm text-muted">Trang {{ $orders->currentPage() }}</span>
                @if ($orders->nextPageUrl())
                    <a href="{{ $orders->nextPageUrl() }}" rel="next" class="col-start-3 row-start-1 inline-flex min-h-11 items-center justify-self-end rounded-lg border border-line bg-surface px-3 text-sm font-semibold text-brand hover:bg-tint focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Trang sau</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
