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

        return $user->role === 'student' && $user->isActive()
            ? Response::allow()
            : Response::deny();
    }

    public function viewPayment(?User $user, Order $order): Response
    {
        if ($user === null) {
            return Response::denyWithStatus(401, 'Vui lòng đăng nhập để xem thanh toán.');
        }

        return $user->role === 'student' && $user->isActive() && $user->getKey() === $order->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function viewAny(User $user): bool
    {
        return $user->role === 'admin' && $user->isActive();
    }

    public function view(User $user, Order $order): bool
    {
        return $this->viewAny($user);
    }
}
