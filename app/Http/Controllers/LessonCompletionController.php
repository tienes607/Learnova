<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lesson;
use App\Services\CompleteLesson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LessonCompletionController extends Controller
{
    public function __invoke(Request $request, Course $course, Lesson $lesson, CompleteLesson $completion): RedirectResponse
    {
        $completion->handle($request->user(), $course, $lesson);

        return to_route('courses.learn', $course)
            ->withFragment('lesson-'.$lesson->id)
            ->with('completed_lesson', $lesson->id);
    }
}
