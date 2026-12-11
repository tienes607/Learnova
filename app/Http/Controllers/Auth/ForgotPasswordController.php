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

    /**
     * Verify the registered email and redirect to the reset-password page.
     */
    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $result = $this->authService->createPasswordResetToken(
            $request->validated('email'),
        );

        return redirect()->route('password.reset', [
            'token' => $result['token'],
            'email' => $result['user']->email,
        ]);
    }
}
