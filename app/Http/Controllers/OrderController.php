<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Models\Course;
use App\Services\CreateOrder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, Course $course, CreateOrder $createOrder): RedirectResponse
    {
        try {
            $order = $createOrder->handle($request->user(), $course, $request->validated('checkout_key'));
        } catch (QueryException $exception) {
            report($exception);

            return to_route('catalog.courses.show', $course)
                ->withErrors(['order' => 'Chưa thể tạo đơn hàng. Vui lòng thử lại sau.']);
        }

        if ($order === null) {
            return to_route('catalog.courses.show', $course)
                ->withErrors(['order' => 'Khóa học đã hết hạn hoặc không khả dụng.']);
        }

        $redirect = to_route('orders.payment.show', $order->order_number);

        return $order->wasRecentlyCreated
            ? $redirect->with('order_created', 'Khởi tạo đơn hàng thành công.')
            : $redirect;
    }
}
