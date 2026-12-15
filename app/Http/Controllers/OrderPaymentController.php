<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiveVnpayNotificationRequest;
use App\Models\EnrollmentGrant;
use App\Models\Order;
use App\Services\ApplyVnpayNotification;
use App\Services\ReconcileVnpayPayments;
use App\Services\VnpayCheckout;
use App\Services\VnpayGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderPaymentController extends Controller
{
    public function show(Order $order, VnpayCheckout $checkout, VnpayGateway $gateway): Response
    {
        $order->expireIfDue(now());

        $hasLearningAccess = $order->status === 'paid' && $order->settled_payment_id !== null
            && EnrollmentGrant::query()
                ->where('payment_id', $order->settled_payment_id)
                ->whereNull('revoked_at')
                ->exists();

        return response()->view('order-payment', [
            'order' => $order,
            'paymentStatus' => $order->paymentStatusLabel(),
            'hasLearningAccess' => $hasLearningAccess,
            'canCheck' => $order->status !== 'paid' && $order->latestPayment !== null && $gateway->canQuery($order->latestPayment),
            ...$checkout->paymentOptions($order),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function check(Order $order, ReconcileVnpayPayments $reconciliation): RedirectResponse
    {
        $redirect = to_route('orders.payment.show', $order->order_number);
        if ($order->status !== 'paid' && $order->latestPayment !== null && ! $reconciliation->check($order->latestPayment)) {
            $redirect->with('payment_check', 'Chưa có kết quả mới từ VNPAY. Bạn có thể kiểm tra lại sau một phút.');
        }

        return $redirect;
    }

    public function store(Request $request, Order $order, VnpayCheckout $checkout): RedirectResponse
    {
        $payUrl = $checkout->start($order, $request->ip());

        if ($payUrl === null) {
            return to_route('orders.payment.show', ['order' => $order->order_number])
                ->withErrors(['payment' => 'Chưa thể mở trang VNPAY. Vui lòng kiểm tra trạng thái đơn hàng.']);
        }

        return redirect()->away($payUrl, 303, ['Cache-Control' => 'private, no-store']);
    }

    public function receiveNotification(ReceiveVnpayNotificationRequest $request, ApplyVnpayNotification $notification): JsonResponse
    {
        return $notification->handle($request->validated('fields'), (string) $request->server('QUERY_STRING'))->response();
    }
}
