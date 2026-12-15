<?php

namespace App\Http\Middleware;

use App\Models\Course;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectInstructorOverviewToCourses
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->isMethod('GET')
            && $request->routeIs('filament.instructor.pages.instructor-revenue-overview')
            && config('course-basic.enabled') === true
            && $request->user()?->can('viewAnyAsInstructor', Course::class)
        ) {
            return redirect()->route('instructor.courses.index');
        }

        return $next($request);
    }
}
