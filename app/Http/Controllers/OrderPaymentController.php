<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiveMomoNotificationRequest;
use App\Models\Order;
use App\Services\ApplyMomoNotification;
use App\Services\MomoCheckout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class OrderPaymentController extends Controller
{
    public function show(Order $order, MomoCheckout $checkout): Response
    {
        $order->expireIfDue(now());

        return response()->view('order-payment', [
            'order' => $order,
            'paymentStatus' => $order->paymentStatusLabel(),
            'canPay' => $checkout->canStart($order),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Order $order, MomoCheckout $checkout): RedirectResponse
    {
        $payUrl = $checkout->start($order);

        if ($payUrl === null) {
            return to_route('orders.payment.show', ['order' => $order->order_number])
                ->withErrors(['payment' => 'Chưa thể mở trang MoMo. Vui lòng kiểm tra trạng thái đơn hàng.']);
        }

        return redirect()->away($payUrl, 303, ['Cache-Control' => 'private, no-store']);
    }

    public function receiveNotification(ReceiveMomoNotificationRequest $request, ApplyMomoNotification $notification): Response
    {
        abort_unless($notification->handle($request->validated(), $request->getContent()), 400);

        return response()->noContent();
    }
}
