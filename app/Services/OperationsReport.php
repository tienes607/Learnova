<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Review;
use App\Models\ReviewReport;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class OperationsReport
{
    /** @return array<string, Builder> */
    public function pending(): array
    {
        return [
            'courses' => CourseSubmission::query()->where('status', 'pending')->has('course')
                ->with('revision:id,title')->oldest('submitted_at')->oldest('id'),
            'reports' => ReviewReport::query()->where('status', 'pending')
                ->with('review.enrollment.course:id,title')->oldest()->oldest('id'),
            'payouts' => Payout::query()->whereIn('status', Payout::OPEN_STATUSES)
                ->where('environment', Payment::revenueEnvironment())->with(['creator', 'assignedAdmin'])
                ->oldest()->oldest('id'),
        ];
    }

    /** @return Builder<Order> */
    public function repeatedFailures(): Builder
    {
        $since = now()->subHour();
        $recent = Payment::query()->where('provider', 'vnpay')
            ->where('environment', Payment::revenueEnvironment())->where('created_at', '>=', $since)
            ->select('order_id')
            ->selectRaw('MAX(CASE WHEN status <> ? OR verified_at IS NULL THEN id ELSE 0 END) as last_other', ['failed'])
            ->groupBy('order_id');

        $streaks = Payment::query()->joinSub($recent, 'recent', 'recent.order_id', '=', 'payments.order_id')
            ->where('provider', 'vnpay')->where('environment', Payment::revenueEnvironment())
            ->where('created_at', '>=', $since)->whereColumn('payments.id', '>', 'recent.last_other')
            ->select('payments.order_id')->selectRaw('COUNT(*) as failures, MAX(payments.created_at) as last_attempt')
            ->groupBy('payments.order_id')->havingRaw('COUNT(*) >= 3');

        return Order::query()->joinSub($streaks, 'streaks', 'streaks.order_id', '=', 'orders.id')
            ->select('orders.*', 'streaks.failures', 'streaks.last_attempt')->latest('last_attempt')->latest('orders.id');
    }

    /** @return array{current: string, previous: string, alert: bool} */
    public function salesComparison(): array
    {
        $end = now('Asia/Ho_Chi_Minh')->startOfDay()->utc();
        $start = $end->copy()->subDays(7);
        $sales = Payment::query()->verifiedSettlement()
            ->where('succeeded_at', '>=', $start->copy()->subDays(7))->where('succeeded_at', '<', $end)
            ->selectRaw('SUM(IF(succeeded_at >= ?, amount, 0)) as recent, SUM(IF(succeeded_at < ?, amount, 0)) as previous', [$start, $start])
            ->first();
        $current = BigInteger::of($sales->recent ?? 0);
        $previous = BigInteger::of($sales->previous ?? 0);

        return [
            'current' => (string) $current, 'previous' => (string) $previous,
            'alert' => ! $previous->isZero() && $current->minus($previous)->abs()->multipliedBy(2)->isGreaterThanOrEqualTo($previous),
        ];
    }

    /** @return Builder<Course> */
    public function quality(): Builder
    {
        $cutoff = now()->subDays(30);
        $ratings = Review::query()->published()->join('enrollments as e', 'e.id', '=', 'reviews.enrollment_id')
            ->where('reviews.created_at', '>=', now()->subDays(60))->select('e.course_id')
            ->selectRaw('AVG(IF(reviews.created_at >= ?, rating, NULL)) as recent_rating,
                AVG(IF(reviews.created_at < ?, rating, NULL)) as previous_rating', [$cutoff, $cutoff])
            ->groupBy('e.course_id');

        $reports = ReviewReport::query()->where('review_reports.status', 'pending')
            ->join('reviews as r', 'r.id', '=', 'review_reports.review_id')
            ->join('enrollments as e', 'e.id', '=', 'r.enrollment_id')
            ->select('e.course_id')->selectRaw('COUNT(*) as pending_reports')->groupBy('e.course_id');

        // A lesson counts once by identity, even if completed before the latest revision.
        $progress = DB::table('enrollments as e')
            ->join('enrollment_grants as g', 'g.enrollment_id', '=', 'e.id')->whereNull('g.revoked_at')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->join('course_revisions as v', 'v.id', '=', 'c.published_revision_id')
            ->crossJoin(DB::raw("JSON_TABLE(v.content_snapshot, '$.sections[*].lessons[*]' COLUMNS (lesson_id BIGINT PATH '$.lesson_id')) AS syllabus"))
            ->where('syllabus.lesson_id', '>', 0)
            ->leftJoin('lesson_progress as lp', fn (JoinClause $join): JoinClause => $join
                ->on('lp.enrollment_id', '=', 'e.id')->on('lp.lesson_id', '=', 'syllabus.lesson_id'))
            ->where('e.started_at', '<=', $cutoff)
            ->select('e.course_id', 'e.id')
            ->selectRaw('MIN(COALESCE(lp.is_completed, 0)) as completed')->groupBy('e.course_id', 'e.id');

        $completion = DB::query()->fromSub($progress, 'progress')->select('course_id')
            ->selectRaw('COUNT(*) as learners, AVG(completed) * 100 as completion_rate')->groupBy('course_id');

        return Course::query()->leftJoinSub($ratings, 'ratings', 'ratings.course_id', '=', 'courses.id')
            ->leftJoinSub($reports, 'reports', 'reports.course_id', '=', 'courses.id')
            ->leftJoinSub($completion, 'completion', 'completion.course_id', '=', 'courses.id')
            ->select('courses.id', 'courses.title', 'recent_rating', 'previous_rating', 'pending_reports', 'learners', 'completion_rate')
            ->where(fn (Builder $query): Builder => $query
                ->whereRaw('previous_rating - recent_rating >= 1')
                ->orWhere('pending_reports', '>=', 3)
                ->orWhere(fn (Builder $rates): Builder => $rates->where('learners', '>=', 5)->where('completion_rate', '<', 30)))
            ->orderByDesc('pending_reports')->orderBy('courses.id');
    }
}
