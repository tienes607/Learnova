<?php

namespace App\Services;

use App\Models\FinancialAdjustment;
use App\Models\Order;
use App\Models\Payout;
use App\Models\User;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InstructorMonthlyStatement
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function __construct(private readonly InstructorRevenueSummary $balances) {}

    /**
     * @return array{month: string, instructor: string, environment: string, generated: string, until: string,
     *     opening: BigInteger, earnings: BigInteger, adjustments: BigInteger, paid: BigInteger, closing: BigInteger,
     *     fees: ?BigInteger, reserved: BigInteger, disputed: BigInteger, waiting: BigInteger, courses: array, sales: array,
     *     changes: array, payouts: array, holds: array}
     */
    public function generate(User $instructor, string $month): array
    {
        Gate::authorize('viewStatement', $instructor);
        $now = CarbonImmutable::now(self::TIMEZONE);
        Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.$now->format('Y-m')],
        ])->validate();
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, self::TIMEZONE);
        $end = $start->endOfMonth()->min($now);

        return DB::transaction(function () use ($instructor, $start, $end, $now, $month): array {
            $balance = $this->balances->calculate($instructor);
            if ($balance['requires_review']) {
                throw ValidationException::withMessages(['month' => 'Cần đối soát dữ liệu phân bổ trước khi xuất sao kê.']);
            }

            $from = $start->utc()->format('Y-m-d H:i:s.u');
            $until = $end->utc()->format('Y-m-d H:i:s.u');
            $allocations = $this->balances->allocations($until)->where('instructor_id', $instructor->id);
            $changes = FinancialAdjustment::query()->where('effective_at', '<=', $until)
                ->whereIn('allocation_id', (clone $allocations)->select('id'));
            $payouts = Payout::query()->where('instructor_id', $instructor->id)->where('environment', $this->balances->environment());
            $paid = (clone $payouts)->where('status', 'succeeded')->where('paid_at', '<=', $until);

            $opening = BigInteger::of((clone $allocations)->where('recognized_at', '<', $from)->sum('instructor_amount'))
                ->plus((clone $changes)->where('effective_at', '<', $from)->sum('instructor_delta'))
                ->minus((clone $paid)->where('paid_at', '<', $from)->sum('amount'));

            $courses = $sales = $adjustmentRows = $transfers = [];
            $fees = $earnings = $adjustments = $paidAmount = BigInteger::zero();
            $monthly = $allocations->where('recognized_at', '>=', $from)
                ->leftJoinSub(FinancialAdjustment::totalsByAllocation($end->utc()), 'deltas', 'deltas.allocation_id', '=', 'revenue_allocations.id')
                ->select('revenue_allocations.*', 'deltas.fee_delta', 'deltas.fee_confirmed')
                ->with(['payment:id,order_id,provider_transaction_id', 'payment.order:id,order_number,course_id,course_title'])
                ->orderBy('recognized_at')->orderBy('revenue_allocations.id');
            foreach ($monthly->lazy() as $allocation) {
                $order = $allocation->payment->order;
                $amount = BigInteger::of($allocation->instructor_amount);
                $fee = $allocation->gateway_fee_amount === null && ! $allocation->fee_confirmed
                    ? null : BigInteger::of($allocation->gateway_fee_amount ?? 0)->plus($allocation->fee_delta ?? 0);
                $fees = $fee === null ? null : $fees?->plus($fee);
                $earnings = $earnings->plus($amount);
                $course = $courses[$order->course_id] ?? self::emptyCourse($order);
                $course['sales']++;
                $course['gross'] = $course['gross']->plus($allocation->basis_amount);
                $course['fees'] = $fee === null ? null : $course['fees']?->plus($fee);
                $course['earned'] = $course['earned']->plus($amount);
                $courses[$order->course_id] = $course;
                $sales[] = [
                    $this->date($allocation->recognized_at), $order->order_number, $allocation->payment->provider_transaction_id,
                    $order->course_title, BigInteger::of($allocation->basis_amount), $fee, $amount, $this->date($allocation->eligible_at),
                ];
            }

            $changes->where('effective_at', '>=', $from)->with('allocation.payment.order:id,course_id,course_title,order_number')
                ->orderBy('effective_at')->orderBy('id');
            foreach ($changes->lazy() as $change) {
                $order = $change->allocation->payment->order;
                $delta = BigInteger::of($change->instructor_delta);
                $adjustments = $adjustments->plus($delta);
                $course = $courses[$order->course_id] ?? self::emptyCourse($order);
                $course['adjusted'] = $course['adjusted']->plus($delta);
                $courses[$order->course_id] = $course;
                $adjustmentRows[] = [
                    $this->date($change->effective_at), $order->order_number, $order->course_title,
                    match ($change->kind) {
                        'gateway_fee_confirmation' => 'Xác nhận phí', 'reversal' => 'Đảo điều chỉnh', default => 'Điều chỉnh',
                    }, $delta, BigInteger::of($change->gateway_fee_delta), $change->reason,
                ];
            }

            foreach ($paid->where('paid_at', '>=', $from)->orderBy('paid_at')->orderBy('id')->cursor() as $payout) {
                $paidAmount = $paidAmount->plus($payout->amount);
                $transfers[] = [
                    $this->date($payout->paid_at), $payout->payout_number, Payout::METHOD_LABELS[$payout->method],
                    $payout->external_reference, BigInteger::of($payout->amount),
                ];
            }

            return [
                'month' => $month, 'instructor' => $instructor->name.' (#'.$instructor->id.')',
                'environment' => $this->balances->environment(), 'generated' => $this->date($now), 'until' => $this->date($end),
                'opening' => $opening, 'earnings' => $earnings, 'adjustments' => $adjustments, 'fees' => $fees,
                'paid' => $paidAmount, 'closing' => $opening->plus($earnings)->plus($adjustments)->minus($paidAmount),
                'courses' => $courses, 'sales' => $sales, 'changes' => $adjustmentRows, 'payouts' => $transfers,
                'reserved' => BigInteger::of($balance['pending_payout']),
                ...$this->currentHolds($payouts, $instructor, $now),
            ];
        });
    }

    /**
     * @param  Builder<Payout>  $payouts
     * @return array{holds: list<array>, disputed: BigInteger, waiting: BigInteger}
     */
    private function currentHolds(Builder $payouts, User $instructor, CarbonImmutable $now): array
    {
        $rows = [];
        foreach ($payouts->whereIn('status', Payout::OPEN_STATUSES)->oldest()->cursor() as $payout) {
            $rows[] = [$this->date($payout->created_at), $payout->payout_number, Payout::STATUS_LABELS[$payout->status], BigInteger::of($payout->amount)];
        }

        $cutoff = $now->utc()->format('Y-m-d H:i:s.u');
        $heldAllocations = $this->balances->allocations($cutoff)->where('instructor_id', $instructor->id)
            ->where(fn (Builder $query): Builder => $query->whereNotNull('disputed_at')->orWhere('eligible_at', '>', $cutoff))
            ->with('payment.order:id,order_number')
            ->withSum(['adjustments as adjusted' => fn (Builder $query): Builder => $query->where('effective_at', '<=', $cutoff)], 'instructor_delta')
            ->withSum(['payoutItems as committed' => fn (Builder $query): Builder => $query
                ->whereHas('payout', fn (Builder $payout): Builder => $payout->where('instructor_id', $instructor->id)
                    ->where('environment', $this->balances->environment())->whereIn('status', [...Payout::OPEN_STATUSES, 'succeeded']))], 'amount');
        $disputed = $waiting = BigInteger::zero();
        foreach ($heldAllocations->orderBy('id')->lazy() as $allocation) {
            $remaining = BigInteger::of($allocation->instructor_amount)->plus($allocation->adjusted ?? 0)->minus($allocation->committed ?? 0);
            $held = BigInteger::max(0, $remaining);
            if ($allocation->disputed_at) {
                $disputed = $disputed->plus($held);
                $rows[] = [$this->date($allocation->disputed_at), $allocation->payment->order->order_number, 'Tranh chấp', $held];
            } else {
                $waiting = $waiting->plus($held);
                $rows[] = [$this->date($allocation->recognized_at), $allocation->payment->order->order_number,
                    'Chờ đến '.$this->date($allocation->eligible_at), $held];
            }
        }

        return ['holds' => $rows, 'disputed' => $disputed, 'waiting' => $waiting];
    }

    /** @return array{title: string, sales: int, gross: BigInteger, fees: ?BigInteger, earned: BigInteger, adjusted: BigInteger} */
    private static function emptyCourse(Order $order): array
    {
        return [
            'title' => $order->course_title, 'sales' => 0, 'gross' => BigInteger::zero(),
            'fees' => BigInteger::zero(), 'earned' => BigInteger::zero(), 'adjusted' => BigInteger::zero(),
        ];
    }

    private function date(CarbonImmutable $date): string
    {
        return $date->setTimezone(self::TIMEZONE)->format('d/m/Y H:i:s');
    }
}
