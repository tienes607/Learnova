<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\InstructorDashboardMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class InstructorDashboardController extends Controller
{
    public function __invoke(Request $request, InstructorDashboardMetrics $metrics): View
    {
        $instructor = $request->user('web');
        abort_unless($instructor instanceof User, 401);

        $hour = now()->hour;
        $greeting = match (true) {
            $hour < 11 => 'Chào buổi sáng',
            $hour < 14 => 'Chào buổi trưa',
            $hour < 18 => 'Chào buổi chiều',
            default => 'Chào buổi tối',
        };

        return view('instructor.dashboard', [
            'heading' => $greeting.', '.$instructor->name,
            'metrics' => $metrics->forInstructor($instructor),
            'instructor' => $instructor,
        ]);
    }
}
