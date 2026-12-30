<?php

use App\Filament\Pages\VnpayPayments;
use App\Filament\Widgets\AlertsGovernanceWidget;
use App\Models\User;
use App\Services\AdminDashboardNavigationMetrics;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('the alerts button opens a panel from the right and loads individual alerts on demand', function () {
    // Other dashboard tests disable lazy loading to inspect the rendered widgets.
    Livewire::flushState();
    $this->actingAs(User::factory()->admin()->create());
    $modal = $this->view('filament.components.topbar-alerts', [
        'unreadCount' => 3,
    ]);

    $modal
        ->assertSeeHtmlInOrder([
            'aria-haspopup="dialog"',
            'aria-controls="admin-alerts-modal"',
            '<template x-teleport="body">',
            'aria-labelledby="admin-alerts-modal.heading"',
            'role="dialog"',
        ])
        ->assertSeeHtml('fi-modal-slide-over-from-end')
        ->assertSeeTextInOrder([
            'Thông báo',
            '3',
            'thông báo chưa đọc',
            'Đang tải thông báo',
        ]);

    expect(substr_count((string) $modal, 'fi-color-notification'))->toBe(2)
        ->and(filament()->getPanel('admin')->getColors()['notification'])->toBe(Color::Orange);
});

test('pending alerts are grouped by type with the latest first and show the local send time on each record link', function () {
    $admin = User::factory()->admin()->create();
    $first = modelFixture('CourseSubmission')['root'];
    $first->course->update(['title' => 'Khóa học A']);
    $first->forceFill(['submitted_at' => '2026-12-01 16:15:00'])->save();
    $second = modelFixture('CourseSubmission')['root'];
    $second->course->update(['title' => 'Khóa học B']);
    $second->forceFill(['submitted_at' => '2026-12-01 18:30:00'])->save();
    $report = modelFixture('ReviewReport')['root'];
    $report->forceFill(['reason' => '<b>Nội dung bị báo cáo</b>', 'created_at' => '2026-12-01 17:05:00'])->save();
    $payout = modelFixture('Payout')['root'];
    $payout->forceFill(['created_at' => '2026-12-01 19:45:00'])->save();
    $removed = modelFixture('CourseSubmission')['root'];
    $removed->course->delete();
    $dismissed = modelFixture('ReviewReport')['root'];
    $dismissed->forceFill(['status' => 'dismissed', 'resolved_by' => $admin->id, 'resolved_at' => now(), 'resolution' => 'Đã kiểm tra'])->save();

    $panel = Livewire::actingAs($admin)->test('admin-alert-list')
        ->assertSeeInOrder([
            'Khóa học chờ duyệt', 'Khóa học B', 'Gửi lúc 01:30 · 02/12/2026',
            'Khóa học A', 'Gửi lúc 23:15 · 01/12/2026',
            'Báo cáo đánh giá', $report->reason, 'Gửi lúc 00:05 · 02/12/2026',
            'Yêu cầu chi trả', $payout->payout_number, 'Gửi lúc 02:45 · 02/12/2026',
        ])
        ->assertSee('Chi trả 2 ₫ cho '.$payout->instructor->name)
        ->assertSee($first->submitter->name.' đã gửi khóa học')
        ->assertSeeHtml('href="'.route('filament.admin.resources.courses.view', $first->course_id).'"')
        ->assertSeeHtml('href="'.route('filament.admin.resources.courses.view', $second->course_id).'"')
        ->assertSeeHtml('href="'.route('filament.admin.resources.review-reports.view', $report).'"')
        ->assertSeeHtml('href="'.route('filament.admin.resources.revenue.payouts.view', $payout).'"')
        ->assertDontSeeHtml('href="'.route('filament.admin.resources.courses.view', $removed->course_id).'"')
        ->assertDontSeeHtml('href="'.route('filament.admin.resources.review-reports.view', $dismissed).'"');

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$panel->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $summaries = $xpath->query('//details[not(@name)]/summary');
    expect($summaries->length)->toBe(3);
    foreach (['Khóa học chờ duyệt 2', 'Báo cáo đánh giá 1', 'Yêu cầu chi trả 1'] as $index => $label) {
        $summary = $summaries->item($index);
        expect($xpath->evaluate('normalize-space(.)', $summary))->toBe($label.' thông báo chưa đọc')
            ->and($summary->parentNode->hasAttribute('open'))->toBeFalse()
            ->and($xpath->query('.//*[contains(@class, "fi-color-notification")]', $summary)->length)->toBe(1);
    }
});

test('a bank transfer in progress remains visible with a duplicate transfer warning', function (): void {
    $payout = modelFixture('Payout')['root'];
    $payout->forceFill(['status' => 'processing', 'approved_at' => now()])->saveOrFail();
    $other = modelFixture('Payout')['root'];
    $other->forceFill(['environment' => 'production'])->saveOrFail();

    Livewire::actingAs(User::factory()->admin()->create())->test('admin-alert-list')
        ->assertDontSeeText($other->payout_number)
        ->assertSeeText($payout->payout_number)->assertSeeText('Không chuyển tiền lần nữa.');
    Livewire::test(AlertsGovernanceWidget::class)
        ->assertDontSeeText($other->payout_number)
        ->assertSeeText($payout->payout_number)->assertSeeText('Cần đối soát, không chuyển lại');
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'payouts.manage')->delete();
    Livewire::test('admin-alert-list')->assertDontSeeText($payout->payout_number);
    Livewire::test(AlertsGovernanceWidget::class)->assertDontSeeText($payout->payout_number);
});

test('only admins with order access see VNPAY alerts for the current environment and can mark them read', function (): void {
    $admin = User::factory()->admin()->create();
    $required = modelFixture('Payment')['root'];
    $required->forceFill(['reconciliation_status' => 'required'])->saveOrFail();
    $other = modelFixture('Payment')['root'];
    $other->forceFill(['reconciliation_status' => 'required', 'environment' => 'production'])->saveOrFail();

    Livewire::actingAs($admin)->test('admin-alert-list')
        ->assertSeeText('VNPAY cần đối soát')->assertSeeText($required->order->order_number)
        ->assertSeeHtml('href="'.VnpayPayments::getUrl(['transaction' => $required->provider_order_id]).'"')
        ->assertDontSeeText($other->order->order_number)
        ->call('markAllRead')->assertSeeText('Đã đọc');
    $this->assertDatabaseHas('admin_alert_reads', ['kind' => 'payment', 'user_id' => $admin->id, 'alert_id' => $required->id]);
    $this->assertDatabaseMissing('admin_alert_reads', ['kind' => 'payment', 'alert_id' => $other->id]);

    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'orders.manage')->delete();
    $restricted = User::factory()->admin()->create();
    Livewire::actingAs($restricted)->test('admin-alert-list')
        ->assertDontSeeText($required->order->order_number)->call('markRead', 'payment', $required->id);
    $this->assertDatabaseMissing('admin_alert_reads', ['user_id' => $restricted->id]);
});

test('each group keeps its full count and other groups stay visible when paging', function () {
    $payout = modelFixture('Payout')['root'];
    for ($index = 1; $index <= 11; $index++) {
        modelFixture('ReviewReport')['root']->forceFill([
            'reason' => "Nội dung thông báo [$index]",
            'created_at' => now()->addDays($index),
        ])->save();
    }

    $panel = Livewire::actingAs(User::factory()->admin()->create())->test('admin-alert-list')
        ->assertSeeTextInOrder(['Báo cáo đánh giá', '11 thông báo', 'Nội dung thông báo [11]'])
        ->assertSee($payout->payout_number)
        ->assertDontSee('Nội dung thông báo [1]')
        ->call('nextPage', 'reportAlertsPage')
        ->assertSee('Nội dung thông báo [1]')
        ->assertSee($payout->payout_number)
        ->assertDontSee('Nội dung thông báo [11]');

    expect(strip_tags($panel->html()))->toContain('11 thông báo');
});

test('the alert panel shows an empty state when nothing needs attention', function () {
    Livewire::actingAs(User::factory()->admin()->create())->test('admin-alert-list')
        ->assertSee('Không có thông báo nào cần xử lý.');
});

test('marking one alert as read persists only for the current admin and preserves the pending record', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $report = modelFixture('ReviewReport')['root'];
    $otherReport = modelFixture('ReviewReport')['root'];
    $metrics = app(AdminDashboardNavigationMetrics::class);

    $panel = Livewire::actingAs($admin)->test('admin-alert-list')
        ->call('markRead', 'report', $report->id)
        ->assertDispatched('refresh-sidebar')
        ->assertSee('Đã đọc')
        ->assertSeeHtml('href="'.route('filament.admin.resources.review-reports.view', $report).'"')
        ->call('markRead', 'report', $report->id);

    $panel->assertViewHas('unreadCounts', fn (array $counts): bool => $counts['report'] === 1);
    expect($metrics->navigationBadge($admin->id, 'report'))->toBe('1')
        ->and($metrics->navigationBadge($otherAdmin->id, 'report'))->toBe('2')
        ->and($report->refresh()->status)->toBe('pending');
    $this->assertDatabaseMissing('admin_alert_reads', ['user_id' => $admin->id, 'kind' => 'report', 'alert_id' => $otherReport->id]);

    Livewire::actingAs($admin)->test('admin-alert-list')->assertSee('Đã đọc');
    Livewire::actingAs($otherAdmin)->test('admin-alert-list')->assertDontSee('Đã đọc');
});

test('marking all alerts as read includes every group and page and leaves later arrivals unread', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    modelFixture('CourseSubmission');
    modelFixture('Payout');
    for ($i = 0; $i < 11; $i++) {
        modelFixture('ReviewReport');
    }

    Livewire::actingAs($admin)->test('admin-alert-list')
        ->call('markAllRead')
        ->assertDispatched('refresh-sidebar')
        ->assertDontSee('Đánh dấu tất cả là đã đọc')
        ->assertDontSee('Đánh dấu đã đọc')
        ->call('nextPage', 'reportAlertsPage')
        ->assertSee('Đã đọc')
        ->assertDontSee('Đánh dấu đã đọc')
        ->call('markAllRead');

    $metrics = app(AdminDashboardNavigationMetrics::class);
    expect($metrics->unreadCounts($admin->id))->toBe(['course' => 0, 'report' => 0, 'payout' => 0, 'payment' => 0, 'payment_wait' => 0])
        ->and($metrics->unreadCounts($otherAdmin->id))->toBe(['course' => 1, 'report' => 11, 'payout' => 1, 'payment' => 0, 'payment_wait' => 0]);
    $document = new DOMDocument;
    $document->loadHTML($this->actingAs($admin)->get('/admin/courses')->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//*[contains(concat(" ", @class, " "), " fi-color-notification ")]')->length)->toBe(0);

    modelFixture('CourseSubmission');
    expect($metrics->unreadCounts($admin->id))->toBe(['course' => 1, 'report' => 0, 'payout' => 0, 'payment' => 0, 'payment_wait' => 0]);
});

test('only existing pending alerts can acquire a read receipt', function () {
    $admin = User::factory()->admin()->create();
    $submission = modelFixture('CourseSubmission')['root'];
    $submission->course->delete();

    Livewire::actingAs($admin)->test('admin-alert-list')
        ->call('markRead', 'course', $submission->id)
        ->call('markAllRead')
        ->call('markRead', 'invalid', $submission->id)
        ->assertNotFound();

    $this->assertDatabaseMissing('admin_alert_reads', ['user_id' => $admin->id]);
});

test('a learner cannot load operational alerts', function () {
    Livewire::actingAs(User::factory()->create())->test('admin-alert-list')->assertForbidden();
});

test('an admin who loses access cannot mark previously loaded alerts as read', function () {
    $admin = User::factory()->admin()->create();
    modelFixture('ReviewReport');
    $panel = Livewire::actingAs($admin)->test('admin-alert-list');
    $admin->forceFill(['status' => 'locked'])->save();

    $panel->call('markAllRead')->assertForbidden();

    $this->assertDatabaseMissing('admin_alert_reads', ['user_id' => $admin->id]);
});
