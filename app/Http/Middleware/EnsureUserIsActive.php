<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->status !== 'active') {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Tài khoản của bạn đã bị khóa.'], 403);
            }

            $redirectTo = match (true) {
                $request->is('admin', 'admin/*') => route('filament.admin.auth.login'),
                $request->is('instructor', 'instructor/*') => route('filament.instructor.auth.login'),
                default => route('home'),
            };

            return redirect($redirectTo)->withErrors([
                'email' => 'Tài khoản của bạn đã bị khóa.',
            ]);
        }

        return $next($request);
    }
}
