<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    /**
     * Display the forgot-password page.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $this->authService->sendPasswordResetLink($request->validated('email'));

        return to_route('password.request')
            ->with('status', 'Nếu tài khoản đang hoạt động, vui lòng kiểm tra email để đặt lại mật khẩu.');
    }
}
