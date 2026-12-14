@extends('layouts.student', ['title' => 'Không tìm thấy đơn hàng'])

@section('content')
    <section class="mx-auto max-w-xl px-4 py-16 text-center">
        <h1 class="font-heading text-heading-3">Không tìm thấy đơn hàng.</h1>
        <p class="mt-3 text-muted">Vui lòng kiểm tra mã đơn hàng và tài khoản đang đăng nhập.</p>
        @can('viewPurchaseHistory', \App\Models\Order::class)
            <a class="learnova-primary mt-6" href="{{ route('orders.index') }}">Xem lịch sử mua hàng</a>
        @endcan
    </section>
@endsection
