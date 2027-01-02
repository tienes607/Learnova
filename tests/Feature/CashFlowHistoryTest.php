<?php

use App\Filament\Instructor\Pages\InstructorCashFlowHistory;
use App\Filament\Pages\CashFlowHistory;
use App\Filament\Resources\Revenue\Pages\ListPayouts;
use App\Filament\Resources\Revenue\Pages\ViewInstructorBalance;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Widgets\PayoutHistoryTableWidget;
use App\Filament\Widgets\RevenueAllocationsHistoryTableWidget;
use App\Models\FinancialAdjustment;
use App\Models\PayoutItem;
use App\Models\User;
use App\Services\InstructorMonthlyStatement;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    Livewire::withoutLazyLoading();
    $this->travelTo(Carbon::parse('2026-12-03 02:00:00'));
});

test('a monthly workbook reconciles opening balance, effective adjustments, actual payouts and current holds', function (): void {
    $previous = cashFlowHistoryFixture('PREVIOUS', '2026-10-31 16:59:59.999999');
    $teacher = $previous['Instructor'];
    $current = cashFlowHistoryFixture('NOVEMBER', '2026-10-31 17:00:00', $teacher);
    $current['Order']->forceFill(['course_title' => '=Learnova & Co'])->saveOrFail();
    $current['RevenueAllocation']->forceFill(['disputed_at' => now(), 'gateway_fee_amount' => 1])->saveOrFail();
    $previous['RevenueAllocation']->forceFill(['eligible_at' => now()->addDay()])->saveOrFail();
    $paidAt = '2026-11-30 16:59:59.999999';
    $previous['Payout']->forceFill([
        'status' => 'succeeded', 'approved_at' => $paidAt, 'confirmed_at' => $paidAt,
        'confirmed_by' => $previous['Admin']->id, 'paid_at' => $paidAt, 'external_reference' => 'BANK-REF',
        'evidence_key' => 'private/receipt', 'evidence_hash' => str_repeat('e', 64),
    ])->saveOrFail();
    $foreign = cashFlowHistoryFixture('FOREIGN', '2026-11-24 00:00:00', $teacher);
    $foreign['Payment']->forceFill(['environment' => 'production'])->saveOrFail();
    $foreign['Payout']->forceFill(['environment' => 'production'])->saveOrFail();
    cashFlowHistoryFixture('OTHER');

    $download = Livewire::actingAs($previous['Admin'])->test(CashFlowHistory::class)
        ->callAction('export_statement', ['instructor_id' => $teacher->id, 'month' => '2026-11'])
        ->assertHasNoActionErrors()->assertFileDownloaded("sao-ke-{$teacher->id}-2026-11.xlsx");
    $path = tempnam(sys_get_temp_dir(), 'statement-');
    $reader = new Reader;
    try {
        file_put_contents($path, base64_decode($download->effects['download']['content'], true));
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        expect(array_column($sheets['Tổng hợp'], 1, 0))->toMatchArray([
            'Số dư đầu kỳ' => 3, 'Doanh thu được chia' => 4, 'Điều chỉnh' => -1, 'Đã chi trả' => 2,
            'Số dư cuối kỳ' => 4, 'Phí cổng của các giao dịch trong kỳ' => 1,
            'Giữ cho lệnh chi trả' => 2, 'Đang tranh chấp' => 1, 'Chưa đến hạn chi' => 1,
        ])->and($sheets['Theo khóa học'][1][1])->toBe('=Learnova & Co')
            ->and($sheets['Giao dịch'])->toHaveCount(2)
            ->and($sheets['Giao dịch'][1][0])->toBe('01/11/2026 00:00:00')
            ->and($sheets['Điều chỉnh'][1][6])->toBe('Điều chỉnh NOVEMBER')
            ->and($sheets['Đã chi trả'][1][3])->toBe('BANK-REF')
            ->and($sheets['Đang giữ lúc xuất'])->toHaveCount(4)
            ->and(json_encode($sheets, JSON_UNESCAPED_SLASHES))->not->toContain('FOREIGN', 'OTHER', 'private/receipt');
    } finally {
        $reader->close();
        unlink($path);
    }
});

test('statement downloads enforce ownership, the selected month and the balance page record', function (): void {
    $own = cashFlowHistoryFixture('OWN');
    $other = cashFlowHistoryFixture('OTHER');
    $instructor = $own['Instructor'];
    Livewire::actingAs($instructor)->test(InstructorCashFlowHistory::class)
        ->callAction('export_statement', ['month' => '2026-11', 'instructor_id' => $other['Instructor']->id])
        ->assertFileDownloaded("sao-ke-{$instructor->id}-2026-11.xlsx");
    expect(fn () => app(InstructorMonthlyStatement::class)->generate($other['Instructor'], '2026-11'))
        ->toThrow(AuthorizationException::class);
    $report = app(InstructorMonthlyStatement::class)->generate($instructor, '2026-11');
    expect($report['fees'])->toBeNull()->and($report['sales'][0][2])->toBe('VNPAY-OWN');
    Livewire::test(InstructorCashFlowHistory::class)
        ->callAction('export_statement', ['month' => '2027-01'])
        ->assertHasActionErrors(['month'])->assertNoFileDownloaded();
    Livewire::actingAs($own['Admin'])->test(ViewInstructorBalance::class, ['record' => $instructor->id])
        ->callAction('export_statement', ['month' => '2026-12'])->assertFileDownloaded("sao-ke-{$instructor->id}-2026-12.xlsx");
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
        ->assertSee('VNPAY-FIRST')
        ->assertSee('VNPAY-SECOND')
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

    foreach ([ListPayouts::class, PayoutHistoryTableWidget::class] as $table) {
        Livewire::test($table)
            ->searchTable('BANK-SECOND')
            ->assertCanSeeTableRecords([$second['Payout']])
            ->assertCanNotSeeTableRecords([$first['Payout']]);
    }

    $this->get(PayoutResource::getUrl('view', ['record' => $second['Payout']], panel: 'admin'))
        ->assertOk()
        ->assertSeeText('Giảng viên đã xóa SECOND')
        ->assertSeeText('Tên lúc mua SECOND')
        ->assertSeeText('VNPAY-SECOND')
        ->assertSeeText($second['Order']->order_number)
        ->assertDontSeeText('VNPAY-FIRST');

    Livewire::test(ListPayouts::class)
        ->searchTable('Giảng viên đã xóa SECOND')
        ->assertCanSeeTableRecords([$second['Payout']])
        ->assertCanNotSeeTableRecords([$first['Payout']]);
});

test('allocation history separates partial paid and pending amounts and releases cancelled items', function (): void {
    $fixture = cashFlowHistoryFixture('PARTIAL');
    $allocation = $fixture['RevenueAllocation'];
    $pending = $fixture['Payout'];
    $paid = $pending->replicate()->forceFill([
        'idempotency_key' => 'paid-'.$pending->id,
        'payout_number' => 'PAY-PAID',
        'amount' => 1,
        'status' => 'succeeded',
        'approved_at' => now(),
        'confirmed_by' => $fixture['Admin']->id,
        'confirmed_at' => now(),
        'paid_at' => now(),
        'external_reference' => 'BANK-PAID',
        'evidence_key' => 'proof/paid',
        'evidence_hash' => str_repeat('e', 64),
    ]);
    $paid->saveOrFail();
    $paid->items()->forceCreate(['allocation_id' => $allocation->id, 'amount' => 1]);

    Livewire::actingAs($fixture['Instructor'])->test(RevenueAllocationsHistoryTableWidget::class)
        ->assertTableColumnStateSet('instructor_amount', '4.00', $allocation)
        ->assertTableColumnStateSet('pending_amount', '2.00', $allocation)
        ->assertTableColumnStateSet('paid_amount', '1.00', $allocation)
        ->filterTable('payout_amount', 'pending')
        ->assertCanSeeTableRecords([$allocation])
        ->filterTable('payout_amount', 'paid')
        ->assertCanSeeTableRecords([$allocation]);

    $pending->forceFill(['status' => 'cancelled', 'failure_reason' => 'Ngân hàng từ chối'])->saveOrFail();

    Livewire::test(RevenueAllocationsHistoryTableWidget::class)
        ->assertTableColumnStateSet('pending_amount', 0, $allocation)
        ->assertTableColumnStateSet('paid_amount', '1.00', $allocation)
        ->filterTable('payout_amount', 'pending')
        ->assertCanNotSeeTableRecords([$allocation]);

    Livewire::test(PayoutHistoryTableWidget::class)
        ->filterTable('status', 'succeeded')
        ->assertCanSeeTableRecords([$paid])
        ->assertCanNotSeeTableRecords([$pending])
        ->removeTableFilters()
        ->assertCanSeeTableRecords([$paid, $pending])
        ->mountAction(TestAction::make('viewItems')->table($pending))
        ->assertMountedActionModalSee('Ngân hàng từ chối');
});

test('both instructor histories separate real transfers from sandbox earnings and receipts', function (): void {
    config(['course-basic.enabled' => true]);
    $own = cashFlowHistoryFixture('SANDBOX');
    $real = cashFlowHistoryFixture('REAL', instructor: $own['Instructor']);
    $real['Payment']->forceFill(['environment' => 'production'])->saveOrFail();
    $real['Payout']->forceFill(['environment' => 'production'])->saveOrFail();

    $this->actingAs($own['Instructor'])->get(route('filament.instructor.pages.instructor-cash-flow-history'))
        ->assertSee('VNPAY-SANDBOX')->assertSee('Điều chỉnh SANDBOX')->assertSee('PAY-SANDBOX')
        ->assertDontSee('VNPAY-REAL')->assertDontSee('Điều chỉnh REAL')->assertDontSee('PAY-REAL');
    $this->get(route('instructor.payouts.index', ['tab' => 'adjustments']))
        ->assertSee('Điều chỉnh SANDBOX')->assertDontSee('Điều chỉnh REAL');
    $this->get(route('instructor.payouts.index', ['status' => 'pending']))
        ->assertSee('Đang giữ 2 ₫')->assertDontSee('VNPAY-REAL');
    $this->get(route('instructor.payouts.evidence.download', $real['Payout']))->assertForbidden();
});

test('instructors can only see their own cash flow and cannot open another payout', function (): void {
    $own = cashFlowHistoryFixture('OWN');
    $other = cashFlowHistoryFixture('OTHER');
    $own['Payout']->forceFill(['destination_snapshot' => ['bank_name' => 'ACB', 'account_number' => '0001200', 'account_holder' => 'Nguyen An']])->saveOrFail();
    $this->actingAs($own['Instructor']);

    $this->get(route('filament.instructor.pages.instructor-cash-flow-history'))
        ->assertOk()
        ->assertSee('VNPAY-OWN')
        ->assertSee('Điều chỉnh OWN')
        ->assertSee('PAY-OWN')
        ->assertDontSee('VNPAY-OTHER')
        ->assertDontSee('Điều chỉnh OTHER')
        ->assertDontSee('PAY-OTHER');

    $action = TestAction::make('viewItems')->table($other['Payout']);

    Livewire::test(PayoutHistoryTableWidget::class)
        ->mountAction($action)
        ->assertActionNotMounted($action);

    Livewire::test(PayoutHistoryTableWidget::class)
        ->mountAction(TestAction::make('viewItems')->table($own['Payout']))
        ->assertMountedActionModalSee('0001200')
        ->assertMountedActionModalSee('Nguyen An');
});

test('cash flow shortcuts use Vietnam dates and retain the selected course', function (string $page, string $role): void {
    $this->travelTo(Carbon::parse('2026-11-24 17:05:00', 'UTC'));
    $fixture = cashFlowHistoryFixture('MIDNIGHT', '2026-11-24 17:00:00');
    $courseId = $fixture['Course']->id;
    $this->actingAs($fixture[$role]);

    Livewire::withQueryParams(['filters' => ['courseId' => $courseId]])
        ->test($page)
        ->callAction(TestAction::make('today')->schemaComponent('quickPeriods', schema: 'filtersForm'))
        ->assertSet('filters.startDate', '2026-11-25')
        ->assertSet('filters.endDate', '2026-11-25')
        ->assertSet('filters.courseId', $courseId)
        ->callAction(TestAction::make('allTime')->schemaComponent('quickPeriods', schema: 'filtersForm'))
        ->assertSet('filters.startDate', null)
        ->assertSet('filters.endDate', null)
        ->assertSet('filters.courseId', $courseId)
        ->call('clearFilters')
        ->assertSet('filters.courseId', null);
})->with([
    'administrator' => [CashFlowHistory::class, 'Admin'],
    'instructor' => [InstructorCashFlowHistory::class, 'Instructor'],
]);

test('the date filter includes both ends of a Vietnam calendar day', function (): void {
    $selectedDate = '2026-11-25';
    $first = cashFlowHistoryFixture('START', '2026-11-24 17:00:00.000000');
    $end = cashFlowHistoryFixture('END', '2026-11-25 16:59:59.999999');
    $before = cashFlowHistoryFixture('BEFORE', '2026-11-24 16:59:59.999999', $first['Instructor']);
    $after = cashFlowHistoryFixture('AFTER', '2026-11-25 17:00:00.000000');
    $first['Instructor']->delete();

    $response = $this->actingAs($first['Admin'])
        ->get(route('filament.admin.pages.finance.cash-flow', [
            'filters' => ['startDate' => $selectedDate, 'endDate' => $selectedDate],
        ]))
        ->assertOk()
        ->assertSee('VNPAY-START')
        ->assertSee('VNPAY-END')
        ->assertSee('Điều chỉnh START')
        ->assertSee('Điều chỉnh END')
        ->assertDontSee('VNPAY-BEFORE')
        ->assertDontSee('VNPAY-AFTER')
        ->assertDontSee('Điều chỉnh BEFORE')
        ->assertDontSee('Điều chỉnh AFTER');

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $cells = (new DOMXPath($document))->query('//td[contains(@class, "fi-ta-cell-payout-number")]');
    $payoutNumbers = collect(iterator_to_array($cells))->map(fn (DOMNode $cell): string => $cell->textContent)->implode(' ');
    expect($payoutNumbers)->toContain('PAY-START', 'PAY-END')->not->toContain('PAY-BEFORE', 'PAY-AFTER');

    Livewire::test(ListPayouts::class)
        ->filterTable('created_at', ['startDate' => $selectedDate, 'endDate' => $selectedDate])
        ->assertCanSeeTableRecords([$first['Payout'], $end['Payout']])
        ->assertCanNotSeeTableRecords([$before['Payout'], $after['Payout']])
        ->filterTable('instructor', $first['Instructor'])
        ->assertCanSeeTableRecords([$first['Payout']])
        ->assertCanNotSeeTableRecords([$before['Payout'], $end['Payout']]);
});

test('an adjustment effective after the sale appears on its own accounting day', function (): void {
    $fixture = cashFlowHistoryFixture('DEFERRED', '2026-11-25 12:00:00');
    $fixture['RevenueAllocation']->adjustments()->sole()
        ->forceFill(['effective_at' => '2026-11-25 17:00:00'])->saveOrFail();

    $this->actingAs($fixture['Instructor'])->get(route('filament.instructor.pages.instructor-cash-flow-history', [
        'filters' => ['startDate' => '2026-11-26', 'endDate' => '2026-11-26'],
    ]))
        ->assertSeeText('Điều chỉnh DEFERRED')
        ->assertSeeText('Chưa có khoản doanh thu được chia.')
        ->assertSeeText('Chưa có lệnh chi trả.');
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
        ->assertSee('VNPAY-SELECTED')
        ->assertSee('Điều chỉnh SELECTED')
        ->assertSee('PAY-SELECTED')
        ->assertDontSee('VNPAY-UNSELECTED')
        ->assertDontSee('Điều chỉnh UNSELECTED')
        ->assertDontSee('PAY-UNSELECTED');

    $action = TestAction::make('viewItems')->table($payout);

    Livewire::test(RevenueAllocationsHistoryTableWidget::class, ['pageFilters' => $filters])
        ->filterTable('payout_amount', 'paid')
        ->assertCanNotSeeTableRecords([$selected['RevenueAllocation']])
        ->filterTable('payout_amount', 'pending')
        ->assertCanSeeTableRecords([$selected['RevenueAllocation']])
        ->assertCanNotSeeTableRecords([$other['RevenueAllocation']]);

    Livewire::test(PayoutHistoryTableWidget::class, ['pageFilters' => $filters])
        ->assertTableColumnStateSet('amount', '3.00', $payout)
        ->assertTableColumnStateSet('course_amount', '2.00', $payout)
        ->mountAction($action)
        ->assertMountedActionModalSee(['Tên lúc mua SELECTED', 'VNPAY-SELECTED'])
        ->assertMountedActionModalDontSee(['Tên lúc mua UNSELECTED', 'VNPAY-UNSELECTED']);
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
    $models['Payment']->forceFill(['provider_transaction_id' => 'VNPAY-'.$reference])->saveOrFail();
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
