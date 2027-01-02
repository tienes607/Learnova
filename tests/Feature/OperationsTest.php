<?php

use App\Filament\Pages\OperationsMonitor;
use App\Filament\Pages\StudentSupport;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Payment;
use App\Models\User;
use App\Services\OperationsReport;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo('2026-12-25 09:00:00');
});

test('support finds a learner by transaction with their order, access and progress', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $student = $models['User'];
    $enrollment = $student->enrollments()->forceCreate(['course_id' => $models['Course']->id, 'enrolled_at' => now()]);
    $enrollment->grant()->forceCreate(['source' => 'paid', 'payment_id' => $models['Payment']->id,
        'source_key' => 'payment-'.$models['Payment']->id, 'granted_at' => now(), 'granted_revision_id' => $models['CourseRevision']->id]);
    $another = User::factory()->create();
    Livewire::actingAs($models['Admin'])->test(StudentSupport::class)
        ->searchTable($models['Payment']->provider_transaction_id)
        ->assertCanSeeTableRecords([$student])->assertCanNotSeeTableRecords([$another])
        ->mountAction(TestAction::make('view')->table($student))
        ->assertMountedActionModalSee([$models['Order']->order_number, 'Đã cấp', 'Chưa có bài học', 'Thanh toán thành công.']);
});

test('the time threshold filters old cases and links to courses reports and unclaimed payouts', function (): void {
    $models = modelFixture('CourseSubmission')['models'];
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $models['CourseSubmission']->forceFill(['submitted_at' => now()->subHours(25)])->saveOrFail();
    $this->get(OperationsMonitor::getUrl(['queue' => 'courses', 'late' => 1]))
        ->assertOk()->assertSeeText('Quá hạn')->assertSee(CourseResource::getUrl('view', ['record' => $models['Course']]));
    $this->get(OperationsMonitor::getUrl(['queue' => 'courses', 'hours' => 48, 'late' => 1]))
        ->assertOk()->assertSeeText('Không có mục nào cần xử lý');
    $report = modelFixture('ReviewReport')['root'];
    $this->get(OperationsMonitor::getUrl(['queue' => 'reports']))->assertOk()->assertSeeText('Báo cáo #'.$report->id);
    $payout = modelFixture('Payout')['root'];
    $payout->creator->forceFill(['status' => 'locked'])->saveOrFail();
    $this->get(OperationsMonitor::getUrl(['queue' => 'payouts']))->assertOk()
        ->assertSeeText($payout->payout_number)->assertSeeText('Cần người tiếp nhận');
});

test('three consecutive verified failures warn on the affected order until another attempt starts', function (): void {
    $order = modelFixture('Order')['root'];
    Payment::factory()->forOrder($order)->failed()->count(3)->create(['verified_at' => now(), 'verification_source' => 'ipn']);
    $this->actingAs(User::factory()->admin()->create())->get(OperationsMonitor::getUrl(['queue' => 'failures']))
        ->assertOk()->assertSeeText('3 lần thất bại')->assertSee(OrderResource::getUrl('view', ['record' => $order]));
    Payment::factory()->forOrder($order)->create();
    expect(app(OperationsReport::class)->repeatedFailures()->count())->toBe(0);
});

test('duplicate payments appear separately and only the settled purchase counts toward the comparison', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $models['Payment']->forceFill(['succeeded_at' => now()->subDays(10)])->saveOrFail();
    Payment::factory()->forOrder($models['Order'])->create([
        'status' => 'succeeded', 'reconciliation_status' => 'required', 'provider_transaction_id' => 'extra-transaction',
        'verification_source' => 'ipn', 'verified_at' => now()->subDay(), 'succeeded_at' => now()->subDay(),
    ]);
    $this->actingAs($models['Admin'])->get(OperationsMonitor::getUrl(['queue' => 'duplicate']))
        ->assertOk()->assertSeeText('Biến động từ 50%')->assertSeeText($models['Order']->order_number);
    expect(app(OperationsReport::class)->salesComparison())->toBe(['current' => '0', 'previous' => '5', 'alert' => true]);
});

test('quality detects a rating drop, pending reports and low completion against the current syllabus', function (): void {
    $models = modelFixture('Review')['models'];
    $course = $models['Course'];
    $models['Review']->forceFill(['created_at' => now()->subDays(40), 'rating' => 5])->saveOrFail();
    $models['CourseRevision']->forceFill(['content_snapshot' => [
        'sections' => [['lessons' => [['lesson_id' => 123]]]],
    ]])->saveOrFail();
    foreach (User::factory()->count(4)->create() as $student) {
        $enrollment = $student->enrollments()->forceCreate([
            'course_id' => $course->id, 'enrolled_at' => now()->subDays(35), 'started_at' => now()->subDays(34),
        ]);
        $enrollment->grant()->forceCreate(['source' => 'free', 'source_key' => 'free-'.$enrollment->id,
            'granted_at' => now()->subDays(35), 'granted_revision_id' => $course->published_revision_id]);
    }
    $review = $enrollment->review()->forceCreate(['rating' => 2, 'comment' => 'Cần bổ sung']);
    foreach (User::factory()->count(3)->create() as $reporter) {
        $review->reports()->forceCreate(['user_id' => $reporter->id, 'reason' => 'Vi phạm']);
    }
    $this->actingAs(User::factory()->admin()->create())->get(OperationsMonitor::getUrl(['queue' => 'quality']))
        ->assertOk()->assertSeeText('Điểm giảm từ 5.0 xuống 2.0 sao')->assertSeeText('3 báo cáo chờ xử lý')
        ->assertSeeText('0.0% hoàn thành trong 5 học viên');
});

test('support and operational data respect management permissions on the server', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get(StudentSupport::getUrl(panel: 'admin'))->assertForbidden();
    $this->get(OperationsMonitor::getUrl(panel: 'admin'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create());
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'orders.manage')->delete();
    $this->get(StudentSupport::getUrl(panel: 'admin'))->assertForbidden();
    $this->get(OperationsMonitor::getUrl(['queue' => 'failures'], panel: 'admin'))->assertForbidden();
});
