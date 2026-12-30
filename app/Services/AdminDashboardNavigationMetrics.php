<?php

namespace App\Services;

use App\Models\CourseSubmission;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\ReviewReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminDashboardNavigationMetrics
{
    private const KINDS = ['course', 'report', 'payout', 'payment', 'payment_wait'];

    /** @return array<string, int> */
    public function unreadCounts(int $userId): array
    {
        $counts = [];
        foreach (self::KINDS as $kind) {
            $counts[$kind] = $this->unreadQuery($userId, $kind)->count();
        }

        return $counts;
    }

    public function navigationBadge(?int $userId, string $kind): ?string
    {
        if ($userId === null) {
            return null;
        }

        $count = $this->unreadQuery($userId, $kind)->count();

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
                'payout_number as subject', 'users.name as detail', 'payouts.amount', 'payouts.status');

        $groups = [];

        foreach (self::KINDS as $kind) {
            $query = match ($kind) {
                'course' => $submissions,
                'report' => $reports,
                'payout' => $payouts,
                'payment', 'payment_wait' => $this->withReadState($userId, $kind)
                    ->join('orders', 'orders.id', '=', 'payments.order_id')
                    ->select('payments.id', 'payments.created_at as occurred_at', 'payments.provider_order_id as record_id',
                        'orders.order_number as subject', 'payments.amount'),
            };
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

    /** @return Builder<Payout> */
    public function pendingPayouts(): Builder
    {
        return Payout::query()->awaitingAdminAction()
            ->where('payouts.environment', Payment::revenueEnvironment())
            ->when(Gate::denies('viewAny', Payout::class), fn (Builder $query): Builder => $query->whereRaw('1 = 0'));
    }

    private function pendingQuery(string $kind): Builder
    {
        return match ($kind) {
            'course' => CourseSubmission::query()
                ->join('courses', 'courses.id', '=', 'course_submissions.course_id')
                ->whereNull('courses.deleted_at')
                ->where('course_submissions.status', 'pending'),
            'report' => ReviewReport::query()->where('review_reports.status', 'pending'),
            'payout' => $this->pendingPayouts(),
            'payment', 'payment_wait' => Payment::query()
                ->where('payments.environment', Payment::revenueEnvironment())
                ->when(Gate::denies('viewAny', Order::class), fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
                ->when($kind === 'payment_wait', fn (Builder $query): Builder => $query->overdueVnpay(),
                    fn (Builder $query): Builder => $query->where('payments.provider', 'vnpay')
                        ->where('payments.reconciliation_status', 'required')),
            default => abort(404),
        };
    }
}
