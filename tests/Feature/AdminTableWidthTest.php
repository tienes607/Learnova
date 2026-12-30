<?php

use App\Filament\Pages\CashFlowHistory;
use App\Filament\Pages\ReconciliationCenter;
use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Instructors\Pages\ListInstructors;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Revenue\Pages\ListInstructorBalances;
use App\Filament\Resources\Revenue\Pages\ListPayouts;
use App\Filament\Resources\ReviewReports\Pages\ListReviewReports;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('admins can switch a management table between its original and alternate widths', function (string $page, bool $startsExpanded): void {
    $originalLabel = $startsExpanded ? 'Thu gọn bảng' : 'Mở rộng bảng';
    $alternateLabel = $startsExpanded ? 'Mở rộng bảng' : 'Thu gọn bảng';

    Livewire::actingAs(User::factory()->admin()->create())
        ->test($page)
        ->assertSeeText($originalLabel)
        ->callAction('toggleTableWidth')
        ->assertSeeText($alternateLabel)
        ->callAction('toggleTableWidth')
        ->assertSeeText($originalLabel);
})->with([
    'instructors' => [ListInstructors::class, false],
    'all courses' => [ListCourses::class, true],
    'all reviews' => [ListReviews::class, true],
    'violation reports' => [ListReviewReports::class, true],
    'orders' => [ListOrders::class, true],
    'VNPAY payments' => [VnpayPayments::class, true],
    'reconciliation center' => [ReconciliationCenter::class, true],
    'instructor balances' => [ListInstructorBalances::class, true],
    'payout history' => [ListPayouts::class, true],
    'revenue history' => [CashFlowHistory::class, true],
]);

test('switching table width keeps the pending course tab selected', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())
        ->withQueryParams(['tab' => 'pending'])
        ->test(ListCourses::class)
        ->assertSet('activeTab', 'pending')
        ->callAction('toggleTableWidth')
        ->assertSeeText('Mở rộng bảng')
        ->assertSet('activeTab', 'pending');
});
