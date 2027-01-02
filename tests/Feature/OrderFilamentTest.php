<?php

use App\Filament\Pages\VnpayPayments;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Support\PaymentDisplayStatus;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\ManageRevenueDisputes;
use App\Services\PublishRevenuePolicy;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

require_once __DIR__.'/../Support/VnpayPurchase.php';

uses(DatabaseTransactions::class);

function publishedCourseForOrder(string $title, array $attributes = []): Course
{
    $course = Course::factory()->create($attributes);
    $revision = CourseRevision::factory()->for($course)->create(['title' => $title]);
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
    ])->save();

    return $course->refresh();
}

test('recent orders widget renders buyer name and email via buyer relationship', function () {
    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create([
        'name' => 'Nguyen Van Hoc Vien',
        'email' => 'hocvien@learnova.test',
    ]);

    $course = publishedCourseForOrder('Laravel Testing Mastery');
    $order = Order::factory()->forCourse($course, $buyer)->create();

    Livewire::actingAs($admin)
        ->test(RecentOrdersWidget::class)
        ->assertOk()
        ->assertSee($order->order_number)
        ->assertSee('Nguyen Van Hoc Vien')
        ->assertSee('hocvien@learnova.test');
});

test('admin can search and filter orders while payment status follows the settled or latest attempt', function () {
    $admin = User::factory()->admin()->create();
    $course = publishedCourseForOrder('Kiểm thử quản lý đơn hàng');
    $buyer = User::factory()->create(['email' => 'order.list@learnova.test']);
    $paid = Order::factory()->forCourse($course, $buyer)->create();
    $paidAt = $paid->created_at->addMinutes(5);
    $settled = Payment::factory()->forOrder($paid)->create([
        'status' => 'succeeded',
        'provider_transaction_id' => 'SETTLED-TRANSACTION',
        'created_at' => $paid->created_at,
        'verified_at' => $paidAt,
        'succeeded_at' => $paidAt,
        'verification_source' => 'ipn',
    ]);
    $paid->forceFill([
        'status' => 'paid',
        'paid_at' => $paidAt,
        'settled_payment_id' => $settled->id,
    ])->save();
    Payment::factory()->forOrder($paid)->create(['created_at' => $paidAt->addMinutes(5)]);

    $expired = Order::factory()->forCourse($course, User::factory()->create())->create([
        'status' => 'expired',
        'created_at' => now()->startOfSecond()->subHours(2),
        'expired_at' => now()->startOfSecond()->subHour(),
    ]);
    Payment::factory()->forOrder($expired)->failed()->create([
        'created_at' => $expired->created_at,
        'verified_at' => $expired->created_at->addMinute(),
        'verification_source' => 'ipn',
    ]);
    Payment::factory()->forOrder($expired)->failed()->create([
        'created_at' => $expired->created_at->addMinutes(2),
    ]);
    $pending = Order::factory()->forCourse($course, User::factory()->create())->create();

    Livewire::actingAs($admin)
        ->test(ListOrders::class)
        ->assertCanSeeTableRecords([$paid, $expired, $pending])
        ->assertSeeHtml('<div class="fi-ta-cell-label">Trạng thái đơn hàng</div>')
        ->assertSeeHtml('<div class="fi-ta-cell-label">Trạng thái thanh toán</div>')
        ->assertTableColumnStateSet('payment_status', PaymentDisplayStatus::Succeeded, $paid)
        ->assertTableColumnStateSet('payment_status', PaymentDisplayStatus::Processing, $expired)
        ->assertTableColumnStateSet('payment_status', null, $pending)
        ->assertSee('Giao dịch đã chốt')
        ->assertSee('Lần thanh toán gần nhất')
        ->filterTable('payment_status', 'succeeded')->assertCanSeeTableRecords([$paid])->assertCountTableRecords(1)
        ->filterTable('payment_status', 'processing')->assertCanSeeTableRecords([$expired])->assertCountTableRecords(1)
        ->filterTable('payment_status', 'none')->assertCanSeeTableRecords([$pending])->assertCountTableRecords(1)
        ->removeTableFilter('payment_status')
        ->searchTable('order.list@learnova.test')
        ->assertCanSeeTableRecords([$paid])
        ->assertCanNotSeeTableRecords([$expired, $pending])
        ->searchTable('')
        ->set('activeTab', 'expired')
        ->assertCanSeeTableRecords([$expired])
        ->assertCanNotSeeTableRecords([$paid, $pending])
        ->searchTable($paid->order_number)
        ->assertSee('Không tìm thấy đơn hàng phù hợp.');
});

test('Excel uses the same search, tab, date, price and verified payment status as the orders table', function (): void {
    $this->travelTo('2050-03-01 12:00:00');
    $admin = User::factory()->admin()->create();
    $course = publishedCourseForOrder('=Khóa học lúc mua', ['price' => 250000, 'sale_price' => null]);
    $buyer = User::factory()->create();
    $chosen = Order::factory()->forCourse($course, $buyer)->create();
    $otherBuyer = Order::factory()->forCourse($course, User::factory()->create())->create();
    $earlier = Order::factory()->forCourse($course, $buyer)->create(['created_at' => now()->subDay()]);
    $more = Order::factory()->forCourse(publishedCourseForOrder('Khác', ['price' => 500000, 'sale_price' => null]), $buyer)->create();
    foreach ([$chosen, $earlier, $more, $otherBuyer] as $order) {
        Payment::factory()->forOrder($order)->failed()->create(['verified_at' => now(), 'verification_source' => 'ipn']);
    }

    $download = Livewire::actingAs($admin)->test(ListOrders::class)
        ->filterTable('payment_status', 'failed')->assertCountTableRecords(4)
        ->filterTable('amount', ['min' => 250000, 'max' => 250000])->assertCountTableRecords(3)
        ->filterTable('created_at', ['from' => '2050-03-01', 'until' => '2050-03-01'])->assertCountTableRecords(2)
        ->set('activeTab', 'pending')->searchTable($buyer->email)
        ->assertCanSeeTableRecords([$chosen])->assertCountTableRecords(1)
        ->callAction('export_orders')->assertFileDownloaded('don-hang-2050-03-01.xlsx');

    $path = tempnam(sys_get_temp_dir(), 'orders-');
    $reader = new Reader;
    try {
        file_put_contents($path, base64_decode($download->effects['download']['content'], true));
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        expect($rows)->toHaveCount(2)->and($rows[1][0])->toBe($chosen->order_number)
            ->and($rows[1][3])->toBe('=Khóa học lúc mua')->and($rows[1][4])->toBe(250000)
            ->and($rows[1][6])->toBe('Thất bại');
    } finally {
        $reader->close();
        unlink($path);
    }
    DB::table('role_permissions')->where('role', 'admin')->where('permission', 'reports.export')->delete();
    Livewire::test(ListOrders::class)->assertActionHidden('export_orders');
});

test('order details show the purchase price and identifiable payment attempts with verified outcomes', function () {
    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create(['name' => 'Học viên xem chi tiết']);
    $course = publishedCourseForOrder('Tên khóa học lúc mua', ['price' => 499000, 'sale_price' => 379000]);
    $order = Order::factory()->forCourse($course, $buyer)->create();
    $course->forceFill(['title' => 'Tên khóa học hiện tại', 'price' => 599000, 'sale_price' => null])->save();
    $url = OrderResource::getUrl('view', ['record' => $order], panel: 'admin');

    $this->actingAs($admin)->get($url)
        ->assertOk()
        ->assertSee('Chưa có giao dịch thanh toán.');

    Payment::factory()->forOrder($order)->failed()->create([
        'provider_order_id' => 'ATTEMPT-VERIFIED',
        'provider_transaction_id' => 'TRANSACTION-VERIFIED',
        'created_at' => $order->created_at,
        'verified_at' => $order->created_at->addMinute(),
        'verification_source' => 'ipn',
    ]);
    Payment::factory()->forOrder($order)->failed()->create([
        'provider_order_id' => 'ATTEMPT-UNVERIFIED',
        'created_at' => $order->created_at->addMinutes(2),
    ]);

    $this->get($url)
        ->assertOk()
        ->assertSee($order->order_number)
        ->assertSee('Học viên xem chi tiết')
        ->assertSee('Tên khóa học lúc mua')
        ->assertDontSee('Tên khóa học hiện tại')
        ->assertSee(Number::currency(379000, in: 'VND'))
        ->assertDontSee(Number::currency(599000, in: 'VND'))
        ->assertSeeInOrder(['ATTEMPT-UNVERIFIED', 'Đang xử lý', 'ATTEMPT-VERIFIED', 'TRANSACTION-VERIFIED', 'Thất bại', 'VNPAY IPN']);
});

test('the timeline orders verified events across attempts without treating an unverified failure as final', function (): void {
    $this->travelTo('2050-03-01 01:00:00');
    config(['services.vnpay.tmn_code' => 'TESTLN01', 'services.vnpay.hash_secret' => 'test-secret-key']);
    $admin = User::factory()->admin()->create();
    app(PublishRevenuePolicy::class)->publish($admin, [
        'effective_from' => '2050-03-01 00:00:00', 'instructor_share_pct' => 70, 'waiting_period_days' => 0,
    ]);
    $order = vnpayOrder();
    $this->travel(1)->minute();
    vnpayAttempt($order, ['status' => 'failed', 'provider_order_id' => 'FIRST-TRY']);
    $this->travel(1)->minute();
    $payment = vnpayAttempt($order);
    $this->travel(1)->minute();
    $ipn = vnpayIpn($payment);
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '00');
    $this->getJson(route('payments.vnpay.ipn', $ipn))->assertJsonPath('RspCode', '02');
    $this->travel(1)->minute();
    app(ManageRevenueDisputes::class)->change($admin, $payment->allocation, true, 'Thông tin nội bộ đối soát');
    $this->travel(1)->minute();
    app(ManageRevenueDisputes::class)->change($admin, $payment->allocation, false, 'Đã kiểm tra');

    $response = $this->actingAs($admin)->get(OrderResource::getUrl('view', ['record' => $order]))
        ->assertOk()->assertSeeTextInOrder([
            'Dòng thời gian đơn hàng', '01/03/2050 08:00:00', 'Học viên tạo đơn hàng',
            'FIRST-TRY', 'Khởi tạo thanh toán VNPAY', $payment->provider_order_id,
            'Nhận phản hồi từ VNPAY IPN', 'Xác minh thanh toán thành công', 'Cấp quyền học', 'Phân bổ doanh thu',
            'Tạm giữ doanh thu do tranh chấp', 'Đã giải quyết tranh chấp',
        ])->assertDontSeeText(['Xác minh thanh toán thất bại', 'Thông tin nội bộ đối soát'])->assertDontSee($ipn['vnp_SecureHash']);
    expect(substr_count($response->getContent(), 'Nhận phản hồi từ VNPAY IPN'))->toBe(1);
});

test('admin can search saved VNPAY payments by transaction code and follow the order link', function () {
    $admin = User::factory()->admin()->create();
    $course = publishedCourseForOrder('Tra cứu giao dịch VNPAY');
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    $payment = Payment::factory()->forOrder($order)->failed()->create([
        'provider_transaction_id' => 'VNPAY-SEARCH-TRANSACTION',
        'verification_source' => 'ipn',
        'verified_at' => now(),
    ]);
    $otherPayment = Payment::factory()->forOrder($order)->create();

    $this->actingAs($admin)
        ->get(VnpayPayments::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('Thanh toán VNPAY')
        ->assertSeeText('Ví demo Learnova · Số dư mô phỏng')
        ->assertSeeHtml('<div class="fi-ta-cell-label">Mã giao dịch VNPAY</div>')
        ->assertSee($order->order_number)
        ->assertSee('VNPAY-SEARCH-TRANSACTION')
        ->assertSee(OrderResource::getUrl('view', ['record' => $order], panel: 'admin'), escape: false);

    Livewire::actingAs($admin)
        ->test(VnpayPayments::class)
        ->searchTable('VNPAY-SEARCH-TRANSACTION')
        ->assertCanSeeTableRecords([$payment])
        ->assertCanNotSeeTableRecords([$otherPayment]);
});

test('VNPAY results from a query alone still show as processing until the IPN arrives', function (): void {
    $order = Order::factory()->forCourse(publishedCourseForOrder('Đang xác minh'), User::factory()->create())->create();
    $payment = Payment::factory()->forOrder($order)->failed()->create([
        'verification_source' => 'query', 'verified_at' => now(),
    ]);

    Livewire::actingAs(User::factory()->admin()->create())->test(VnpayPayments::class)
        ->assertTableColumnStateSet('status', PaymentDisplayStatus::Processing, $payment)
        ->assertTableColumnFormattedStateSet('verification_source', 'Truy vấn VNPAY', $payment);
});

test('admins can see reconciliation statuses and filter VNPAY payments that need reconciliation', function (): void {
    $admin = User::factory()->admin()->create();
    $course = publishedCourseForOrder('Đối soát giao dịch VNPAY');
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    $payments = Payment::factory()->forOrder($order);
    $required = $payments->create(['reconciliation_status' => 'required']);
    $none = $payments->create();
    $resolved = $payments->create([
        'reconciliation_status' => 'resolved',
        'reconciled_by' => $admin->id,
        'reconciled_at' => now(),
        'reconciliation_outcome' => 'no_change',
        'reconciliation_reference' => 'VNPAY-RECONCILED',
    ]);

    Livewire::actingAs($admin)
        ->test(VnpayPayments::class)
        ->assertCanSeeTableRecords([$required, $none, $resolved])
        ->assertTableColumnFormattedStateSet('reconciliation_status', 'Cần đối soát', $required)
        ->assertTableColumnFormattedStateSet('reconciliation_status', 'Không yêu cầu', $none->refresh())
        ->assertTableColumnFormattedStateSet('reconciliation_status', 'Đã đối soát', $resolved)
        ->filterTable('needs_reconciliation')
        ->assertCanSeeTableRecords([$required])
        ->assertCanNotSeeTableRecords([$none, $resolved])
        ->removeTableFilter('needs_reconciliation')
        ->assertCanSeeTableRecords([$required, $none, $resolved]);
});

test('missing order redirects an admin to the list with a notification', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/orders/999999999')
        ->assertRedirect('/admin/orders');

    Notification::assertNotified('Đơn hàng không tồn tại.');
});

test('admin sees a load error when the order query fails and can load orders on retry', function () {
    $admin = User::factory()->admin()->create();
    $course = publishedCourseForOrder('Tải lại danh sách đơn hàng');
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    $orderQueryFailed = false;
    DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$orderQueryFailed): void {
        if (! $orderQueryFailed && str_contains($sql, 'select count(*) as aggregate from `orders`')) {
            $orderQueryFailed = true;

            throw new QueryException('mysql', $sql, $bindings, new RuntimeException('Simulated order query failure'));
        }
    });

    Livewire::actingAs($admin)
        ->test(ListOrders::class)
        ->assertOk()
        ->assertSee('Không thể tải danh sách đơn hàng.')
        ->assertCanNotSeeTableRecords([$order])
        ->searchTable($order->order_number)
        ->assertCanSeeTableRecords([$order])
        ->assertDontSee('Không thể tải danh sách đơn hàng.');
});

test('order and VNPAY pages require an active admin', function (string $role, string $status) {
    $user = User::factory()->create(['role' => $role, 'status' => $status]);
    $this->actingAs($user);

    $this->get('/admin/orders')->assertForbidden();
    $this->get('/admin/orders/999999999')->assertForbidden();
    $this->get('/admin/sales/vnpay-payments')->assertForbidden();
})->with([
    'student' => ['student', 'active'],
    'instructor' => ['instructor', 'active'],
    'locked admin' => ['admin', 'locked'],
]);

test('guests must sign in to see the order and VNPAY pages', function () {
    $this->get('/admin/orders')->assertRedirect('/admin/login');
    $this->get('/admin/orders/999999999')->assertRedirect('/admin/login');
    $this->get('/admin/sales/vnpay-payments')->assertRedirect('/admin/login');
});

test('orders are read only for an admin in Filament', function () {
    $admin = User::factory()->admin()->create();
    $course = publishedCourseForOrder('Đơn hàng chỉ đọc');
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    $this->actingAs($admin);

    expect(OrderResource::canView($order))->toBeTrue()
        ->and(OrderResource::canCreate())->toBeFalse()
        ->and(OrderResource::canEdit($order))->toBeFalse()
        ->and(OrderResource::canDelete($order))->toBeFalse()
        ->and(OrderResource::canDeleteAny())->toBeFalse();
});

test('overdue orders appear as expired before the scheduled update without failing a payment', function (): void {
    $this->freezeSecond();
    $course = publishedCourseForOrder('Lịch sử');
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    $payment = Payment::factory()->forOrder($order)->create(['status' => 'processing']);
    $this->travel(60)->minutes();
    $current = Order::factory()->forCourse($course, User::factory()->create())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(ListOrders::class)
        ->assertTableColumnStateSet('status', 'expired', $order)
        ->set('activeTab', 'pending')->assertCanNotSeeTableRecords([$order])
        ->set('activeTab', 'expired')->assertCanSeeTableRecords([$order])
        ->set('activeTab', 'all')->filterTable('status', 'expired')
        ->assertCanSeeTableRecords([$order])->assertCanNotSeeTableRecords([$current]);

    $this->artisan('orders:expire')->assertSuccessful();
    expect($order->refresh()->status)->toBe('expired')
        ->and($payment->refresh()->status)->toBe('processing')
        ->and($current->refresh()->status)->toBe('pending');
});
