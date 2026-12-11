<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LoginController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    /**
     * Display the login page.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $validated = $request->safe()->only(['email', 'password']);

        $this->authService->login(
            email: $validated['email'],
            password: $validated['password'],
            remember: $request->boolean('remember'),
            ipAddress: $request->ip(),
        );

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
