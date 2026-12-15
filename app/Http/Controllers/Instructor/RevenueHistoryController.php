<?php

namespace App\Http\Controllers\Instructor;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use App\Services\InstructorRevenueSummary;
use Brick\Math\BigInteger;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueHistoryController extends Controller
{
    public function __construct(
        private InstructorRevenueSummary $revenueSummary,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $instructor */
        $instructor = $request->user('web');

        abort_unless($instructor->hasPermission('payouts.view-own'), 403);

        $activeTab = in_array($request->query('tab'), ['allocations', 'payouts', 'adjustments'], true)
            ? (string) $request->query('tab')
            : 'allocations';

        $startDate = CashFlowHistoryFilters::date($request->query('start_date'))?->toDateString();
        $endDate = CashFlowHistoryFilters::date($request->query('end_date'))?->toDateString();
        $courseId = CashFlowHistoryFilters::courseId($request->query('course_id'));
        $status = is_string($request->query('status')) ? trim($request->query('status')) : null;
        if ($status === '') {
            $status = null;
        }

        $dateFilters = [
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];

        $courses = Course::withTrashed()
            ->where(fn (Builder $owned): Builder => $owned
                ->where('instructor_id', $instructor->id)
                ->orWhereHas('orders.payments.allocation', fn (Builder $allocs): Builder => $allocs
                    ->where('instructor_id', $instructor->id)))
            ->orderBy('title')
            ->get(['id', 'title']);

        $summary = $this->revenueSummary->calculate($instructor);
        $demoWallet = Payment::usesSandbox() ? $instructor->demoWallet()->first() : null;

        $pendingBalance = null;
        if (! $summary['requires_review']) {
            $pendingBalance = (string) BigInteger::of($summary['earned'] ?? 0)->minus($summary['paid'] ?? 0);
            if (BigInteger::of($pendingBalance)->isNegative()) {
                $pendingBalance = '0';
            }
        }

        $overview = [
            'sandbox' => Payment::usesSandbox(),
            'requires_review' => $summary['requires_review'],
            'payouts_blocked' => $summary['payouts_blocked'],
            'can_receive_payouts' => $instructor->hasPermission('payouts.receive'),
            'demo_wallet_code' => $demoWallet?->code,
            'demo_wallet_balance' => $demoWallet !== null ? $this->revenueSummary->formatAmount($demoWallet->balance()) : null,
            'payout_account' => Arr::only($instructor->payout_account ?? [], ['bank_name', 'account_number', 'account_holder']),
            'earned' => $this->revenueSummary->formatAmount($summary['earned']),
            'paid' => $this->revenueSummary->formatAmount($summary['paid']),
            'available' => $this->revenueSummary->formatAmount($summary['available']),
            'pending_payout' => $this->revenueSummary->formatAmount($summary['pending_payout']),
            'remaining' => $this->revenueSummary->formatAmount($pendingBalance),
        ];

        $allocations = null;
        $payouts = null;
        $adjustments = null;

        if ($activeTab === 'allocations') {
            $allocationsQuery = CashFlowHistoryFilters::applyDateRange(
                RevenueAllocation::query()->where('instructor_id', $instructor->id)
                    ->whereRelation('payment', 'environment', Payment::revenueEnvironment()),
                'recognized_at',
                $dateFilters,
            )
                ->when($courseId, fn (Builder $query, int $id): Builder => $query->whereHas(
                    'payment.order',
                    fn (Builder $orders): Builder => $orders->where('course_id', $id),
                ))
                ->when($status, fn (Builder $query, string $state): Builder => match ($state) {
                    'pending' => $query->whereHas('payoutItems', $this->payoutItemsWithStatuses(Payout::OPEN_STATUSES)),
                    'paid' => $query->whereHas('payoutItems', $this->payoutItemsWithStatuses(['succeeded'])),
                    'disputed' => $query->whereNotNull('disputed_at'),
                    'eligible' => $query->whereNull('disputed_at')->where('eligible_at', '<=', now())
                        ->whereRelation('payment', 'reconciliation_status', '!=', 'required'),
                    'held' => $query->whereNull('disputed_at')->where(fn (Builder $held): Builder => $held
                        ->where('eligible_at', '>', now())->orWhereRelation('payment', 'reconciliation_status', 'required')),
                    default => $query,
                })
                ->withSum(['payoutItems as pending_amount' => $this->payoutItemsWithStatuses(Payout::OPEN_STATUSES)], 'amount')
                ->withSum(['payoutItems as paid_amount' => $this->payoutItemsWithStatuses(['succeeded'])], 'amount')
                ->withSum(['adjustments as effective_delta' => fn (Builder $query): Builder => $query
                    ->where('effective_at', '<=', now()->format('Y-m-d H:i:s.u'))], 'instructor_delta')
                ->with([
                    'policy:id,fee_rule',
                    'payment:id,order_id,provider_transaction_id,environment,reconciliation_status',
                    'payment.order:id,course_title,order_number',
                ])
                ->orderByDesc('recognized_at');

            $allocations = $allocationsQuery->paginate(10)->withQueryString();
        } elseif ($activeTab === 'payouts') {
            $filterItems = fn (Builder $items): Builder => $items
                ->whereHas('allocation', fn (Builder $allocs): Builder => $allocs->where('instructor_id', $instructor->id))
                ->when($courseId, fn (Builder $q, int $id): Builder => $q->whereHas(
                    'allocation.payment.order',
                    fn (Builder $orders): Builder => $orders->where('course_id', $id),
                ));

            $payoutsQuery = CashFlowHistoryFilters::applyDateRange(
                Payout::query()->where('instructor_id', $instructor->id)->where('environment', Payment::revenueEnvironment()),
                'created_at',
                $dateFilters,
            )
                ->select([
                    'id', 'instructor_id', 'payout_number', 'amount', 'method', 'status', 'external_reference',
                    'destination_snapshot', 'evidence_key', 'evidence_hash', 'created_by', 'confirmed_by',
                    'confirmed_at', 'failure_reason', 'created_at', 'paid_at',
                ])
                ->when($courseId, fn (Builder $query): Builder => $query
                    ->whereHas('items', $filterItems)
                    ->withSum(['items as course_amount' => $filterItems], 'amount'))
                ->when(
                    $status !== null && array_key_exists($status, Payout::STATUS_LABELS),
                    fn (Builder $query): Builder => $query->where('status', $status),
                )
                ->withCount(['items as matched_items_count' => $filterItems])
                ->with([
                    'creator:id,name',
                    'confirmer:id,name',
                    'items' => fn (HasMany $items): Builder => $filterItems($items->getQuery())->with([
                        'allocation:id,payment_id',
                        'allocation.payment:id,order_id,provider_transaction_id',
                        'allocation.payment.order:id,course_title,order_number',
                    ]),
                ])
                ->orderByDesc('created_at');

            $payouts = $payoutsQuery->paginate(10)->withQueryString();
        } else {
            $adjustmentsQuery = CashFlowHistoryFilters::applyDateRange(
                FinancialAdjustment::query()->whereHas(
                    'allocation',
                    fn (Builder $allocs): Builder => $allocs->where('instructor_id', $instructor->id)
                        ->whereRelation('payment', 'environment', Payment::revenueEnvironment()),
                ),
                'effective_at',
                $dateFilters,
            )
                ->when($courseId, fn (Builder $query, int $id): Builder => $query->whereHas(
                    'allocation.payment.order',
                    fn (Builder $orders): Builder => $orders->where('course_id', $id),
                ))
                ->when($status, fn (Builder $query, string $state): Builder => match ($state) {
                    'effective' => $query->where('effective_at', '<=', now()),
                    'upcoming' => $query->where('effective_at', '>', now()),
                    default => $query,
                })
                ->with([
                    'allocation:id,instructor_id,payment_id',
                    'allocation.payment:id,order_id,provider_transaction_id',
                    'allocation.payment.order:id,course_title,order_number',
                ])
                ->orderByDesc('effective_at');

            $adjustments = $adjustmentsQuery->paginate(10)->withQueryString();
        }

        return view('instructor.revenue.index', [
            'activeTab' => $activeTab,
            'overview' => $overview,
            'courses' => $courses,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'course_id' => $courseId,
                'status' => $status,
            ],
            'allocations' => $allocations,
            'payouts' => $payouts,
            'adjustments' => $adjustments,
            'payoutStatusLabels' => Payout::STATUS_LABELS,
            'timezone' => CashFlowHistoryFilters::TIMEZONE,
        ]);
    }

    public function downloadEvidence(Request $request, Payout $payout): StreamedResponse
    {
        /** @var User $instructor */
        $instructor = $request->user('web');

        abort_unless($instructor->can('downloadEvidence', $payout), 403);

        $disk = Storage::disk('local');
        abort_unless($payout->evidence_key && $disk->exists($payout->evidence_key), 404);
        abort_unless(
            hash_file('sha256', $disk->path($payout->evidence_key)) === $payout->evidence_hash,
            409,
            'Biên nhận không khớp với bản đã lưu khi xác nhận chi trả.',
        );

        return $disk->download($payout->evidence_key);
    }

    /** @param  list<string>  $statuses */
    private function payoutItemsWithStatuses(array $statuses): Closure
    {
        return fn (Builder $items): Builder => $items->whereHas('payout', fn (Builder $payouts): Builder => $payouts
            ->whereIn('status', $statuses)
            ->whereColumn('payouts.instructor_id', 'revenue_allocations.instructor_id')
            ->where('environment', Payment::query()->select('environment')->whereColumn('payments.id', 'revenue_allocations.payment_id')));
    }
}
