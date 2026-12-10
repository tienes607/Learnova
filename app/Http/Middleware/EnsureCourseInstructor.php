<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCourseInstructor
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('course-basic.enabled') === true, 503, 'Course Basic chưa được bật.');

        Auth::shouldUse('web');
        $user = $request->user('web');
        abort_if($user === null, 401, 'Bạn cần đăng nhập.');
        abort_unless(
            $user->role === 'instructor' && $user->status === 'active' && ! $user->trashed(),
            403,
            'Tài khoản không có quyền quản lý khóa học.'
        );

        return $next($request);
    }
}
