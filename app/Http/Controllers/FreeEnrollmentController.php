<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFreeEnrollmentRequest;
use App\Models\Course;
use App\Services\EnrollFreeCourse;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;

class FreeEnrollmentController extends Controller
{
    public function store(StoreFreeEnrollmentRequest $request, Course $course, EnrollFreeCourse $enrollFreeCourse): RedirectResponse
    {
        try {
            $result = $enrollFreeCourse->handle($request->user(), $course);
        } catch (QueryException $exception) {
            report($exception);

            return to_route('catalog.courses.show', $course)
                ->withErrors(['order' => 'Chưa thể đăng ký khóa học miễn phí lúc này. Vui lòng thử lại sau.']);
        }

        return match ($result['outcome']) {
            EnrollFreeCourse::OUTCOME_ENROLLED => to_route('learning.show', $course)
                ->with('status', 'Đăng ký khóa học miễn phí thành công. Chúc bạn học tốt!'),
            EnrollFreeCourse::OUTCOME_ALREADY_ENROLLED => to_route('learning.show', $course),
            EnrollFreeCourse::OUTCOME_REVOKED => to_route('catalog.courses.show', $course)
                ->withErrors(['order' => 'Quyền học của bạn cho khóa học này hiện đang bị thu hồi. Vui lòng liên hệ quản trị viên để được hỗ trợ.']),
            default => to_route('catalog.courses.show', $course)
                ->withErrors(['order' => 'Khóa học hiện không khả dụng để đăng ký miễn phí.']),
        };
    }
}
