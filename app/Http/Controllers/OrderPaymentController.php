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
    public function show(Order $order): Response
    {
        $order->expireIfDue(now());
        $payment = $order->latestPayment;
        $confirmedFailure = $payment?->status === 'failed' && $payment->verified_at !== null;
        $paymentStatus = match (true) {
            $order->status === 'paid' => 'Thanh toán thành công.',
            $payment?->status === 'succeeded' && $payment->reconciliation_status === 'required' => 'MoMo đã xác nhận giao dịch. Đơn hàng đang được đối soát.',
            $confirmedFailure => 'Thanh toán thất bại.',
            $payment !== null => 'Đang xử lý thanh toán.',
            default => 'Chưa thanh toán.',
        };

        return response()->view('order-payment', [
            'order' => $order,
            'paymentStatus' => $paymentStatus,
            'canPay' => $order->status === 'pending' && ($confirmedFailure || $payment === null
                || (in_array($payment->status, ['pending', 'processing', 'unknown'], true)
                    && ($payment->verified_at === null || $payment->result_code === '1000'))),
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
