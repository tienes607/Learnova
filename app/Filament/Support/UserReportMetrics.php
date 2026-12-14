<?php

namespace App\Filament\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

class UserReportMetrics
{
    public function activeStudents(): int
    {
        return User::query()
            ->where('role', User::ROLE_STUDENT)
            ->where('status', User::STATUS_ACTIVE)
            ->count();
    }

    public function totalThrough(Carbon $end): int
    {
        return $this->registeredThrough($end)->count();
    }

    /**
     * @return array{users_count: int, students_count: int, instructors_count: int, active_students_count: int}
     */
    public function totals(Carbon $start, Carbon $end): array
    {
        $row = $this->registrationCounts($start, $end)->firstOrFail();
        $students = (int) $row->students_count;
        $instructors = (int) $row->instructors_count;

        return [
            'users_count' => $students + $instructors,
            'students_count' => $students,
            'instructors_count' => $instructors,
            'active_students_count' => (int) $row->active_students_count,
        ];
    }

    public function registrationCounts(Carbon $start, Carbon $end): Builder
    {
        return $this->registeredThrough($end)
            ->where('created_at', '>=', $start->format('Y-m-d H:i:s.u'))
            ->selectRaw("COUNT(CASE WHEN role = 'student' THEN 1 END) as students_count")
            ->selectRaw("COUNT(CASE WHEN role = 'instructor' THEN 1 END) as instructors_count")
            ->selectRaw("COUNT(CASE WHEN role = 'student' AND status = 'active' THEN 1 END) as active_students_count");
    }

    private function registeredThrough(Carbon $end): Builder
    {
        return User::query()
            ->whereIn('role', ['student', 'instructor'])
            ->where('created_at', '<=', $end->format('Y-m-d H:i:s.u'))
            ->toBase();
    }
}
