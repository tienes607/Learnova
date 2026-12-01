<?php

use App\Filament\Instructor\Pages\InstructorCashFlowHistory;
use App\Filament\Widgets\PayoutHistoryTableWidget;
use App\Models\FinancialAdjustment;
use App\Models\PayoutItem;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    Livewire::withoutLazyLoading();
    $this->travelTo(Carbon::parse('2026-12-03 02:00:00'));
});

test('admins see all allocations, adjustments and payouts with their transaction references', function (): void {
    $first = cashFlowHistoryFixture('FIRST');
    $second = cashFlowHistoryFixture('SECOND');
    $paidAt = '2026-11-25 03:45:00';
    $second['Payout']->forceFill([
        'status' => 'succeeded',
        'approved_at' => $paidAt,
        'confirmed_at' => $paidAt,
        'confirmed_by' => $second['Admin']->id,
        'paid_at' => $paidAt,
        'external_reference' => 'BANK-SECOND',
        'evidence_key' => 'proof/second',
        'evidence_hash' => str_repeat('e', 64),
    ])->saveOrFail();
    $second['Instructor']->update(['name' => 'Giảng viên đã xóa SECOND']);
    $second['Instructor']->delete();

    $this->actingAs($first['Admin'])
        ->get(route('filament.admin.pages.finance.cash-flow'))
        ->assertOk()
        ->assertSee('MOMO-FIRST')
        ->assertSee('MOMO-SECOND')
        ->assertSee('Giảng viên đã xóa SECOND')
        ->assertSee('Tên lúc mua SECOND')
        ->assertSee('Căn cứ tính')
        ->assertSeeHtml('<div class="fi-ta-cell-label">Tỷ lệ chia</div>')
        ->assertSeeHtml('<div class="fi-ta-cell-label">Số tiền điều chỉnh</div>')
        ->assertSeeHtml('<div class="fi-ta-cell-label">Mã chi trả</div>')
        ->assertSee('Điều chỉnh FIRST')
        ->assertSee('Điều chỉnh SECOND')
        ->assertSee('PAY-FIRST')
        ->assertSee('PAY-SECOND')
        ->assertSee('BANK-SECOND')
        ->assertSee('Chờ chi trả')
        ->assertSee('Đã chi trả')
        ->assertSee('25/11/2026 10:45');
});

test('instructors can only see their own cash flow and cannot open another payout', function (): void {
    $own = cashFlowHistoryFixture('OWN');
    $other = cashFlowHistoryFixture('OTHER');
    $this->actingAs($own['Instructor']);

    $this->get(route('filament.instructor.pages.instructor-cash-flow-history'))
        ->assertOk()
        ->assertSee('MOMO-OWN')
        ->assertSee('Điều chỉnh OWN')
        ->assertSee('PAY-OWN')
        ->assertDontSee('MOMO-OTHER')
        ->assertDontSee('Điều chỉnh OTHER')
        ->assertDontSee('PAY-OTHER');

    $action = TestAction::make('viewItems')->table($other['Payout']);

    Livewire::test(PayoutHistoryTableWidget::class)
        ->mountAction($action)
        ->assertActionNotMounted($action);
});

test('the date filter includes both ends of a Vietnam calendar day', function (): void {
    $selectedDate = '2026-11-25';
    $first = cashFlowHistoryFixture('START', '2026-11-24 17:00:00.000000');
    cashFlowHistoryFixture('END', '2026-11-25 16:59:59.999999');
    cashFlowHistoryFixture('BEFORE', '2026-11-24 16:59:59.999999');
    cashFlowHistoryFixture('AFTER', '2026-11-25 17:00:00.000000');

    $this->actingAs($first['Admin'])
        ->get(route('filament.admin.pages.finance.cash-flow', [
            'filters' => ['startDate' => $selectedDate, 'endDate' => $selectedDate],
        ]))
        ->assertOk()
        ->assertSee('MOMO-START')
        ->assertSee('MOMO-END')
        ->assertSee('Điều chỉnh START')
        ->assertSee('Điều chỉnh END')
        ->assertSee('PAY-START')
        ->assertSee('PAY-END')
        ->assertDontSee('MOMO-BEFORE')
        ->assertDontSee('MOMO-AFTER')
        ->assertDontSee('Điều chỉnh BEFORE')
        ->assertDontSee('Điều chỉnh AFTER')
        ->assertDontSee('PAY-BEFORE')
        ->assertDontSee('PAY-AFTER');
});

test('the course filter preserves a payout total and shows the matching items and subtotal', function (): void {
    $selected = cashFlowHistoryFixture('SELECTED');
    $other = cashFlowHistoryFixture('UNSELECTED', instructor: $selected['Instructor']);
    $selected['Course']->delete();
    $payout = $selected['Payout'];
    $payout->forceFill(['amount' => 3])->saveOrFail();
    $payout->items()->save((new PayoutItem)->forceFill(['allocation_id' => $other['RevenueAllocation']->id, 'amount' => 1]));
    $filters = ['courseId' => $selected['Course']->id];
    $this->actingAs($selected['Instructor']);

    $this->get(route('filament.instructor.pages.instructor-cash-flow-history', ['filters' => $filters]))
        ->assertOk()
        ->assertSee('MOMO-SELECTED')
        ->assertSee('Điều chỉnh SELECTED')
        ->assertSee('PAY-SELECTED')
        ->assertDontSee('MOMO-UNSELECTED')
        ->assertDontSee('Điều chỉnh UNSELECTED')
        ->assertDontSee('PAY-UNSELECTED');

    $action = TestAction::make('viewItems')->table($payout);

    Livewire::test(PayoutHistoryTableWidget::class, ['pageFilters' => $filters])
        ->assertTableColumnStateSet('amount', '3.00', $payout)
        ->assertTableColumnStateSet('course_amount', '2.00', $payout)
        ->mountAction($action)
        ->assertMountedActionModalSee(['Tên lúc mua SELECTED', 'MOMO-SELECTED'])
        ->assertMountedActionModalDontSee(['Tên lúc mua UNSELECTED', 'MOMO-UNSELECTED']);
});

test('an unmatched course shows empty states on all history tables', function (): void {
    $own = cashFlowHistoryFixture('OWN');
    $other = cashFlowHistoryFixture('OTHER');

    $this->actingAs($own['Instructor'])
        ->get(route('filament.instructor.pages.instructor-cash-flow-history', [
            'filters' => ['courseId' => $other['Course']->id],
        ]))
        ->assertOk()
        ->assertSee('Chưa có khoản doanh thu được chia.')
        ->assertSee('Chưa có điều chỉnh tài chính.')
        ->assertSee('Chưa có lệnh chi trả.')
        ->assertDontSee('Tên lúc mua OTHER');
});

test('the instructor course selector finds an archived course and excludes courses from other instructors', function (): void {
    $own = cashFlowHistoryFixture('OWN');
    $other = cashFlowHistoryFixture('OTHER');
    $own['Course']->update(['title' => 'Đối soát của tôi']);
    $other['Course']->update(['title' => 'Đối soát của người khác']);
    $own['Course']->delete();
    $this->actingAs($own['Instructor']);

    Livewire::test(InstructorCashFlowHistory::class)
        ->call('callSchemaComponentMethod', 'filtersForm.courseId', 'getSearchResultsForJs', ['search' => 'Đối soát'])
        ->assertReturned([[
            'label' => 'Đối soát của tôi',
            'value' => (string) $own['Course']->id,
            'isDisabled' => false,
        ]]);
});

test('a student cannot access either history page', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('filament.admin.pages.finance.cash-flow'))->assertForbidden();
    $this->get(route('filament.instructor.pages.instructor-cash-flow-history'))->assertForbidden();
});

/** @return array<string, Model> */
function cashFlowHistoryFixture(string $reference, string $date = '2026-11-25 01:00:00', ?User $instructor = null): array
{
    $models = modelFixture('PayoutItem')['models'];

    if ($instructor) {
        foreach (['Course', 'Order', 'RevenueAllocation', 'Payout'] as $model) {
            $models[$model]->forceFill(['instructor_id' => $instructor->id])->saveOrFail();
        }

        $models['Instructor'] = $instructor;
    }

    $models['Order']->forceFill(['course_title' => 'Tên lúc mua '.$reference])->saveOrFail();
    $models['Payment']->forceFill(['provider_transaction_id' => 'MOMO-'.$reference])->saveOrFail();
    $models['RevenueAllocation']->forceFill(['recognized_at' => $date, 'eligible_at' => '2026-11-26 02:00:00'])->saveOrFail();
    $models['Payout']->forceFill(['payout_number' => 'PAY-'.$reference, 'created_at' => $date])->saveOrFail();

    FinancialAdjustment::query()->forceCreate([
        'allocation_id' => $models['RevenueAllocation']->id,
        'idempotency_key' => 'history-'.$models['Payout']->idempotency_key,
        'kind' => 'manual',
        'instructor_delta' => -1,
        'platform_delta' => 0,
        'basis_delta' => -1,
        'gateway_fee_delta' => 0,
        'reason' => 'Điều chỉnh '.$reference,
        'approved_by' => $models['Admin']->id,
        'approved_at' => $date,
        'effective_at' => $date,
        'evidence_key' => 'proof/'.$reference,
        'evidence_hash' => str_repeat('a', 64),
    ]);

    return $models;
}
