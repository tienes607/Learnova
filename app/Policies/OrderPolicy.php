<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function viewPurchaseHistory(?User $user): Response
    {
        if ($user === null) {
            return Response::denyWithStatus(401, 'Vui lòng đăng nhập để xem lịch sử mua hàng.');
        }

        return $user->hasPermission('orders.view-own')
            ? Response::allow()
            : Response::deny();
    }

    public function viewPayment(?User $user, Order $order): Response
    {
        if ($user === null) {
            return Response::denyWithStatus(401, 'Vui lòng đăng nhập để xem thanh toán.');
        }

        return $user->hasPermission('orders.pay-own') && $user->getKey() === $order->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.manage');
    }

    public function view(User $user, Order $order): bool
    {
        return $this->viewAny($user);
    }
}
