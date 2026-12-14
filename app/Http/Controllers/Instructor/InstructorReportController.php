<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\InstructorReportMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InstructorReportController extends Controller
{
    public function __construct(private InstructorReportMetrics $metrics) {}

    public function courseStats(Request $request): View
    {
        return view('instructor.reports.course-stats', [
            'report' => $this->metrics->courseStats($this->instructor($request)),
        ]);
    }

    public function students(Request $request): View
    {
        return view('instructor.reports.students', [
            'report' => $this->metrics->studentStats($this->instructor($request)),
        ]);
    }

    public function revenue(Request $request): View
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:7_days,30_days,3_months,12_months'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ], [
            'end_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
            'start_date.date' => 'Ngày bắt đầu không hợp lệ.',
            'end_date.date' => 'Ngày kết thúc không hợp lệ.',
        ]);
        $filters = [
            'period' => $validated['period'] ?? '30_days',
            'startDate' => $validated['start_date'] ?? null,
            'endDate' => $validated['end_date'] ?? null,
        ];

        return view('instructor.reports.revenue', [
            'report' => $this->metrics->revenue($this->instructor($request), $filters),
            'filters' => $filters,
        ]);
    }

    private function instructor(Request $request): User
    {
        $instructor = $request->user('web');
        if (! $instructor instanceof User) {
            throw ValidationException::withMessages(['email' => 'Bạn cần đăng nhập để xem báo cáo.']);
        }

        return $instructor;
    }
}
