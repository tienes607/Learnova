<?php

namespace App\Services;

use App\Models\CourseSubmission;
use App\Models\Payout;
use App\Models\ReviewReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminDashboardNavigationMetrics
{
    private const KINDS = ['course', 'report', 'payout'];

    /** @return array<string, int> */
    public function unreadCounts(int $userId): array
    {
        $counts = [];
        foreach (self::KINDS as $kind) {
            $counts[$kind] = $this->unreadQuery($userId, $kind)->count();
        }

        return $counts;
    }

    public function navigationBadge(?int $userId, string $kind, ?string $payoutEnvironment = null): ?string
    {
        if ($userId === null) {
            return null;
        }

        $count = $this->unreadQuery($userId, $kind)
            ->when($payoutEnvironment !== null, fn (Builder $query) => $query->where('payouts.environment', $payoutEnvironment))
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public function markRead(int $userId, string $kind, int $id): void
    {
        $query = $this->receiptSource($userId, $kind)->whereKey($id);
        DB::table('admin_alert_reads')->insertOrIgnoreUsing(['user_id', 'kind', 'alert_id'], $query);
    }

    public function markAllRead(int $userId): void
    {
        $sources = array_map(fn (string $kind) => $this->receiptSource($userId, $kind)->toBase(), self::KINDS);
        $query = array_shift($sources);
        foreach ($sources as $source) {
            $query->unionAll($source);
        }

        DB::table('admin_alert_reads')->insertOrIgnoreUsing(['user_id', 'kind', 'alert_id'], $query);
    }

    /** @return array<string, LengthAwarePaginator> */
    public function paginateGroups(int $userId): array
    {
        $submissions = $this->withReadState($userId, 'course')
            ->join('users as submitters', 'submitters.id', '=', 'course_submissions.submitted_by')
            ->select('course_submissions.id', 'submitted_at as occurred_at', 'courses.id as record_id',
                'courses.title as subject', 'submitters.name as detail');

        $reports = $this->withReadState($userId, 'report')
            ->join('reviews', 'reviews.id', '=', 'review_reports.review_id')
            ->join('enrollments', 'enrollments.id', '=', 'reviews.enrollment_id')
            ->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->select('review_reports.id', 'review_reports.created_at as occurred_at', 'review_reports.id as record_id',
                'courses.title as subject', 'review_reports.reason as detail');

        $payouts = $this->withReadState($userId, 'payout')
            ->join('users', 'users.id', '=', 'payouts.instructor_id')
            ->select('payouts.id', 'payouts.created_at as occurred_at', 'payouts.id as record_id',
                'payout_number as subject', 'users.name as detail', 'payouts.amount');

        $groups = [];

        foreach (['course' => $submissions, 'report' => $reports, 'payout' => $payouts] as $kind => $query) {
            $page = $query->addSelect('admin_alert_reads.read_at')->toBase()
                ->orderByDesc('occurred_at')
                ->orderByDesc($query->getModel()->getQualifiedKeyName())
                ->paginate(10, pageName: $kind.'AlertsPage');

            if ($page->total() > 0) {
                $groups[$kind] = $page;
            }
        }

        return $groups;
    }

    private function unreadQuery(int $userId, string $kind): Builder
    {
        return $this->withReadState($userId, $kind)->whereNull('admin_alert_reads.alert_id');
    }

    private function withReadState(int $userId, string $kind): Builder
    {
        $query = $this->pendingQuery($kind);
        $key = $query->getModel()->getQualifiedKeyName();

        return $query->leftJoin('admin_alert_reads', function (JoinClause $join) use ($key, $kind, $userId): void {
            $join->on('admin_alert_reads.alert_id', '=', $key)
                ->where('admin_alert_reads.kind', $kind)
                ->where('admin_alert_reads.user_id', $userId);
        });
    }

    private function receiptSource(int $userId, string $kind): Builder
    {
        $query = $this->pendingQuery($kind);

        return $query->selectRaw('? as user_id, ? as kind', [$userId, $kind])
            ->addSelect($query->getModel()->getQualifiedKeyName());
    }

    private function pendingQuery(string $kind): Builder
    {
        return match ($kind) {
            'course' => CourseSubmission::query()
                ->join('courses', 'courses.id', '=', 'course_submissions.course_id')
                ->whereNull('courses.deleted_at')
                ->where('course_submissions.status', 'pending'),
            'report' => ReviewReport::query()->where('review_reports.status', 'pending'),
            'payout' => Payout::query()->whereIn('payouts.status', ['requested', 'unknown']),
            default => abort(404),
        };
    }
}
