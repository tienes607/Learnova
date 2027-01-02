<?php

use App\Filament\Pages\AdminDashboard;
use App\Filament\Support\FormatAdminDashboardAlerts;
use App\Filament\Widgets\AdminKpiOverview;
use App\Filament\Widgets\AlertsGovernanceWidget;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Filament\Widgets\TodayTasksWidget;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Models\User;
use App\Services\AdminDashboardMetrics;
use Filament\Actions\Testing\TestAction;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('the admin login link opens the shared login page', function () {
    $this->get('/admin/login')->assertRedirectToRoute('login');
});

/**
 * FR-67 — Admin Dashboard: truy cập và hiển thị các chỉ số tổng quan.
 * FR-67 BR01: Dữ liệu được làm mới mỗi khi load lại trang.
 */
test('admin can access the admin dashboard', function () {
    Livewire::withoutLazyLoading();
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get('/admin/admin-dashboard')
        ->assertOk()
        ->assertSee('Tổng quan Quản trị')
        ->assertSee('Xuất báo cáo tổng hợp')
        ->assertSee('Tạo thông báo toàn sàn')
        ->assertSeeInOrder([
            'Phân bổ Tỷ trọng Chuyên ngành Đào tạo',
            'Khóa học được quan tâm nhất',
            'Bảng theo dõi Giao dịch Đơn hàng gần nhất',
        ]);
});

test('dashboard KPI cards and chart headings link to their reports', function (): void {
    Livewire::withoutLazyLoading();
    $response = $this->actingAs(User::factory()->admin()->create())->get('/admin/admin-dashboard')->assertOk();

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    foreach ([
        'Tổng tiền thanh toán xác minh' => '/admin/reports/revenue',
        'Học viên ghi danh' => '/admin/enrollments',
        'Khóa học đang mở bán' => '/admin/reports/courses',
        'Cảnh báo cần xử lý gấp' => '/admin/review-reports?tab=pending',
        'Thống kê Doanh thu' => '/admin/reports/revenue',
        'Thống kê Lượt Ghi danh' => '/admin/enrollments',
        'Phân bổ Tỷ trọng Chuyên ngành Đào tạo' => '/admin/enrollments',
        'Khóa học được quan tâm nhất' => '/admin/enrollments',
    ] as $label => $destination) {
        $links = $xpath->query("//main//a[contains(normalize-space(.), '{$label}')]");
        expect($links->length)->toBe(1, $label)
            ->and($links->item(0)->getAttribute('href'))->toBe(url($destination));
    }
});

test('recent order rows open their order details', function (): void {
    $order = Order::factory()->forCourse(dashboardPublishedCourse(100000), User::factory()->create())->create();

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(RecentOrdersWidget::class)
        ->assertSeeHtml('href="'.route('filament.admin.resources.orders.view', ['record' => $order]).'"');
});

test('admin layout places search and the authenticated name in the sidebar without a topbar', function () {
    $admin = User::factory()->admin()->create([
        'name' => 'Le Minh Anh',
    ]);

    $response = $this->actingAs($admin)->get('/admin/admin-dashboard');

    $response->assertOk()
        ->assertSee('Le Minh Anh')
        ->assertDontSee('fi-topbar')
        ->assertSee('fi-sidebar-header-controls');
});

test('sidebar links preload the selected panel page on hover', function (string $role, string $page, string $destination): void {
    if ($role === 'instructor') {
        config(['course-basic.enabled' => false]);
    }

    $user = User::factory()->create(['role' => $role]);

    $response = $this->actingAs($user)->get($page)->assertOk();

    $response->assertSeeHtml('href="'.url($destination).'" wire:navigate.hover');
})->with([
    'admin' => ['admin', '/admin/admin-dashboard', '/admin/courses?tab=pending'],
    'instructor' => ['instructor', '/instructor', '/instructor/finance/history'],
]);

test('admin sidebar highlights only the current destination', function (string $destination): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get($destination)->assertOk();

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $sidebar = new DOMXPath($document);
    $activeLinks = $sidebar->query('//nav[@class="fi-sidebar-nav"]//a[@aria-current="page"]');

    expect($activeLinks->length)->toBe(1);
    expect($activeLinks->item(0)->getAttribute('href'))->toBe(url($destination));
})->with([
    'dashboard' => ['/admin/admin-dashboard'],
    'system stats' => ['/admin/reports/system'],
    'revenue stats' => ['/admin/reports/revenue'],
    'user stats' => ['/admin/reports/users'],
    'course stats' => ['/admin/reports/courses'],
    'enrollment stats' => ['/admin/enrollments'],
    'review stats' => ['/admin/reports/reviews'],
    'instructor quality' => ['/admin/reports/instructor-quality'],
    'cash flow history' => ['/admin/finance/cash-flow'],
    'all courses' => ['/admin/courses'],
    'pending courses' => ['/admin/courses?tab=pending'],
]);

/**
 * FR-67: Chỉ admin được truy cập dashboard.
 */
test('students cannot access the admin dashboard', function () {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/admin-dashboard')
        ->assertForbidden();
});

test('instructors cannot access the admin dashboard', function () {
    $instructor = User::factory()->create(['role' => 'instructor']);

    $this->actingAs($instructor)
        ->get('/admin/admin-dashboard')
        ->assertForbidden();
});

/**
 * FR-67: AdminDashboard đăng ký đúng các widgets.
 */
test('admin dashboard registers the correct widgets', function () {
    $page = new AdminDashboard;
    $widgets = array_map(fn (string|WidgetConfiguration $widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget, $page->getWidgets());

    expect($widgets)->toContain(AdminKpiOverview::class)
        ->toContain(TodayTasksWidget::class)
        ->toContain(RecentOrdersWidget::class)
        ->toContain(AlertsWidget::class)
        ->toContain(CategoryDistributionWidget::class)
        ->toContain(AlertsGovernanceWidget::class);
});

test('admin dashboard alert formatter builds the panel link for a security alert', function () {
    $securityLog = new AuditLog;
    $securityLog->id = 12;
    $securityLog->action = 'auth.failed';
    $securityLog->reason = 'Repeated failed login';

    $alerts = app(FormatAdminDashboardAlerts::class)->handle(
        new Collection,
        new Collection,
        new Collection,
        (new AuditLog)->newCollection([$securityLog]),
    );

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['code'])->toBe('#SEC-012')
        ->and($alerts[0]['title'])->toBe('auth.failed')
        ->and($alerts[0]['description'])->toBe('Repeated failed login')
        ->and($alerts[0]['url'])->toBe(route('filament.admin.pages.system-audit-log'));
});

/**
 * FR-68 BR01 / FR-69 BR01: Chỉ tính giao dịch xác minh thành công.
 * Không tính giao dịch failed hoặc pending.
 */
test('kpi overview only counts verified successful payments as revenue', function () {
    $course = dashboardPublishedCourse(100000);
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    dashboardSettleOrder($order);

    Payment::factory()->forOrder($order)->create([
        'amount' => 50000,
    ]);

    Payment::factory()->forOrder($order)->create([
        'amount' => 100000,
        'status' => 'succeeded',
        'provider_transaction_id' => (string) Str::uuid(),
        'verification_source' => 'ipn',
        'verified_at' => now(),
        'succeeded_at' => now(),
        'reconciliation_status' => 'required',
    ]);

    $chart = new class extends RevenueChartWidget
    {
        public function amounts(): array
        {
            return $this->getData()['datasets'][0]['data'];
        }
    };
    expect(array_sum($chart->amounts()))->toEqual(100000);

    $monthlyCharts = app(AdminDashboardMetrics::class)->monthlyCharts(['categoryId' => $course->category_id]);
    expect($monthlyCharts['revenue'])->toBe([...array_fill(0, 11, 0.0), 0.1]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/admin-dashboard')
        ->assertSee('100.000 ₫')
        ->assertDontSee('150.000 ₫');
});

/**
 * FR-73 BR01: Rating trung bình làm tròn đến 1 chữ số thập phân.
 */
test('kpi overview shows rounded average rating to 1 decimal place', function () {
    foreach ([4, 5, 5] as $rating) {
        $review = modelFixture('Review')['root'];
        $review->rating = $rating;
        $review->saveOrFail();
    }

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/admin-dashboard')
        ->assertSee('4.7 ★ (3)');
});

/**
 * FR-67: Cảnh báo vi phạm chờ xử lý hiển thị đúng.
 */
test('alerts widget shows pending review reports', function () {
    $pendingReport = modelFixture('ReviewReport')['root'];
    $olderReport = modelFixture('ReviewReport')['root'];
    $olderReport->forceFill(['created_at' => now()->subDay()])->saveOrFail();
    for ($i = 0; $i < 4; $i++) {
        modelFixture('ReviewReport');
    }
    $dismissedReport = modelFixture('ReviewReport')['root'];
    $admin = User::factory()->admin()->create();
    $dismissedReport->forceFill([
        'status' => 'dismissed',
        'resolved_by' => $admin->id,
        'resolved_at' => now(),
        'resolution' => 'Đã kiểm tra',
    ])->saveOrFail();

    Livewire::withoutLazyLoading()
        ->actingAs($admin)
        ->test(AlertsWidget::class)
        ->assertCanSeeTableRecords([$pendingReport])
        ->assertCanNotSeeTableRecords([$olderReport, $dismissedReport])
        ->assertSeeHtml('href="'.route('filament.admin.resources.review-reports.view', ['record' => $pendingReport]).'"')
        ->call('setPage', 2, 'alertsPage')
        ->assertCanSeeTableRecords([$olderReport])
        ->assertCanNotSeeTableRecords([$pendingReport, $dismissedReport])
        ->call('setPage', 1, 'alertsPage')
        ->assertCanSeeTableRecords([$pendingReport]);
});

/**
 * FR-69 BR01: Thống kê điều chỉnh tài chính sử dụng đúng cột kind và basis_delta.
 */
test('admin dashboard renders financial adjustments from kind and basis_delta', function () {
    $admin = User::factory()->admin()->create();
    $course = dashboardPublishedCourse(200000);
    $order = Order::factory()->forCourse($course, User::factory()->create())->create();
    $payment = dashboardSettleOrder($order);

    $policyId = DB::table('revenue_policies')->insertGetId([
        'version' => ((int) RevenuePolicy::max('version')) + 1,
        'effective_from' => now()->subDay(),
        'instructor_rate' => '0.700000',
        'basis_rule' => 'net_paid_before_gateway_fee',
        'fee_bearer' => 'platform',
        'fee_rule' => 'platform_absorbs_gateway_fee',
        'rounding_rule' => 'half_up_instructor_remainder_platform',
        'waiting_period_days' => 14,
        'eligibility_basis' => 'payment_verified_at',
        'approved_by' => $admin->id,
        'approved_at' => now(),
        'created_at' => now(),
    ]);

    $allocationId = DB::table('revenue_allocations')->insertGetId([
        'payment_id' => $payment->id,
        'instructor_id' => $course->instructor_id,
        'policy_id' => $policyId,
        'basis_amount' => 200000,
        'instructor_rate' => 0.700000,
        'instructor_amount' => 140000,
        'platform_amount' => 60000,
        'rounding_delta' => 0,
        'currency' => 'VND',
        'recognized_at' => now(),
        'eligible_at' => now()->addDays(14),
        'created_at' => now(),
    ]);

    DB::table('financial_adjustments')->insert([
        'allocation_id' => $allocationId,
        'reverses_id' => null,
        'idempotency_key' => 'adj-manual-'.uniqid(),
        'kind' => 'manual',
        'instructor_delta' => -35000,
        'platform_delta' => -15000,
        'basis_delta' => -50000,
        'gateway_fee_delta' => 0,
        'reason' => 'Điều chỉnh hoàn tiền thử nghiệm',
        'approved_by' => $admin->id,
        'approved_at' => now(),
        'effective_at' => now(),
        'evidence_key' => 'test-proof',
        'evidence_hash' => str_repeat('a', 64),
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get('/admin/admin-dashboard')
        ->assertOk()
        ->assertSee('Hoàn tiền và điều chỉnh: -50.000');
});

/**
 * FR-67: Cảnh báo bảo mật / kiểm toán hệ thống đọc từ cột action của bảng audit_logs.
 */
test('admin dashboard renders recent security audit log alerts from action', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    DB::table('audit_logs')->insert([
        'actor_id' => $admin->id,
        'subject_user_id' => $admin->id,
        'action' => 'auth.failed',
        'idempotency_key' => 'audit-test-'.uniqid(),
        'reason' => 'Đăng nhập thất bại nhiều lần',
        'occurred_at' => now(),
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get('/admin/admin-dashboard')
        ->assertOk()
        ->assertSee('auth.failed')
        ->assertSee('Đăng nhập thất bại nhiều lần');
});

/**
 * FR-71: Biểu đồ phân bổ chuyên ngành thống kê cả danh mục con nơi khóa học được gán.
 */
test('category distribution widget includes child categories before page filters initialize', function (): void {
    $student = User::factory()->create(['role' => 'student']);
    $root = Category::factory()->create(['name' => 'Root Category']);
    $child = Category::factory()->for($root, 'parent')->create(['name' => 'Child Web Dev']);
    $course = dashboardPublishedCourse(100000, $child);

    (new Enrollment)->forceFill([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $widget = new class extends CategoryDistributionWidget
    {
        public function exposeData(): array
        {
            return $this->getData();
        }
    };

    $widget->pageFilters = null;
    $data = $widget->exposeData();

    expect($data['labels'])->toBe(['Child Web Dev']);
    expect($data['datasets'][0]['data'])->toBe([1]);
});

test('alerts governance widget renders full-width widget wrapper and single-column list', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    DB::table('audit_logs')->insert([
        'actor_id' => $admin->id,
        'subject_user_id' => $admin->id,
        'action' => 'auth.failed',
        'idempotency_key' => 'audit-bar-'.uniqid(),
        'reason' => 'Kiểm tra hiển thị 1 thanh',
        'occurred_at' => now(),
        'created_at' => now(),
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin/admin-dashboard')
        ->assertOk()
        ->assertSee('fi-wi-widget')
        ->assertSee('alerts-governance')
        ->assertDontSee('md:grid-cols-2');

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $alerts = new DOMXPath($document);
    $alert = $alerts->query('//a[contains(@class, "admin-alert-card") and contains(., "auth.failed")]')->item(0);

    expect($alert?->getAttribute('href'))->toBe(route('filament.admin.pages.system-audit-log'));
});

test('admin dashboard renders date, order status, and category filters above widgets', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin);

    Livewire::test(AdminDashboard::class)
        ->assertOk()
        ->assertSee('Từ ngày')
        ->assertSee('Đến ngày')
        ->assertSee('Trạng thái đơn hàng')
        ->assertSee('Danh mục khóa học')
        ->assertSee('Xóa bộ lọc');
});

test('admin dashboard clearFilters resets all active filters and session state', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin);

    Livewire::test(AdminDashboard::class)
        ->set('filters', [
            'startDate' => '2026-11-01',
            'endDate' => '2026-11-28',
            'orderStatus' => 'paid',
            'categoryId' => '1',
        ])
        ->call('clearFilters')
        ->assertSet('filters.startDate', null)
        ->assertSet('filters.endDate', null)
        ->assertSet('filters.orderStatus', null)
        ->assertSet('filters.categoryId', null);
});

test('dashboard export links carry the current filters and update when cleared', function () {
    $category = Category::factory()->create();
    $filters = ['startDate' => now()->subWeek()->toDateString(), 'orderStatus' => 'paid', 'categoryId' => (string) $category->id];

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(AdminDashboard::class)
        ->set('filters', $filters)
        ->assertSee(route('filament.admin.dashboard.report', ['format' => 'xlsx'] + $filters))
        ->assertDontSeeHtml('href="'.e(route('filament.admin.dashboard.report', ['format' => 'xlsx'] + $filters)).'" wire:navigate')
        ->assertSee(route('filament.admin.dashboard.report', ['format' => 'print'] + $filters))
        ->call('clearFilters')
        ->assertDontSee(route('filament.admin.dashboard.report', ['format' => 'xlsx'] + $filters));
});

test('the dashboard separates learners and enrollments and only counts available courses as open', function (): void {
    $learner = User::factory()->create();
    $category = Category::factory()->create();
    Course::factory()->for($category)->create(['status' => 'draft']);
    foreach ([1, 2] as $number) {
        $course = dashboardPublishedCourse(100000, $category);
        Enrollment::query()->forceCreate(['course_id' => $course->id, 'user_id' => $learner->id, 'enrolled_at' => now()]);
    }
    $filters = ['categoryId' => $category->id, 'period' => 'all_time'];
    expect(app(AdminDashboardMetrics::class)->summary($filters))->toMatchArray([
        'enrolledStudents' => 1, 'newEnrollments' => 2, 'courses' => 3, 'publishedCourses' => 2,
    ]);
    Livewire::actingAs(User::factory()->admin()->create())->test(AdminKpiOverview::class, ['pageFilters' => $filters])
        ->assertSeeText('2 lượt ghi danh')->assertSeeText('3 khóa học');
});

test('today tasks link to the work queues and flag a missing scheduler run', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->withoutLazyLoading()->test(TodayTasksWidget::class)
        ->assertSeeText(['Việc cần xử lý hôm nay', 'Giao dịch trùng', 'Lệnh chi cần xử lý', 'Chờ quá 24 giờ', 'Đối soát tự động'])
        ->assertSee('group=duplicate')->assertSee('queue=failures');
});

test('the all time dashboard and its export include enrollments before this month', function (): void {
    $this->travelTo(now()->parse('2030-01-03 12:00:00'));
    modelFixture('Enrollment');
    $this->actingAs(User::factory()->admin()->create());

    $report = Livewire::test(AdminDashboard::class)
        ->callAction(TestAction::make('allTime')->schemaComponent('quickPeriods', schema: 'filtersForm'));
    $filters = $report->get('filters');
    $url = route('filament.admin.dashboard.report', ['format' => 'print'] + $filters);

    $report->assertSee($url);
    expect(app(AdminDashboardMetrics::class)->summary($filters)['newEnrollments'])->toBe(1);
    $this->get($url)->assertSeeTextInOrder(['Lượt ghi danh toàn thời gian', '1', 'lượt']);
});

test('admin can export the same filtered dashboard figures to print and Excel', function () {
    $category = Category::factory()->create(['name' => '=Learnova & Co']);
    $selected = dashboardPublishedCourse(120000, $category);
    $other = dashboardPublishedCourse(300000);
    foreach ([$selected, $other] as $course) {
        dashboardSettleOrder(Order::factory()->forCourse($course, User::factory()->create())->create());
    }
    $filters = ['categoryId' => $category->id, 'orderStatus' => 'paid', 'endDate' => now()->toDateString()];
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('filament.admin.dashboard.report', ['format' => 'print'] + $filters))
        ->assertOk()
        ->assertSee('=Learnova & Co')
        ->assertSee('120.000')
        ->assertDontSee('420.000')
        ->assertSee('Đã thanh toán');

    $download = $this->get(route('filament.admin.dashboard.report', ['format' => 'xlsx'] + $filters))
        ->assertOk()
        ->assertDownload()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $path = tempnam(sys_get_temp_dir(), 'dashboard-report-');
    $reader = new Reader;
    try {
        file_put_contents($path, $download->streamedContent());
        $reader->open($path);
        $values = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();
                $values[$cells[0]] = $cells[1] ?? null;
            }
        }
        expect($values['Tổng tiền thanh toán xác minh'])->toBe(120000)
            ->and($values['Danh mục khóa học'])->toBe('=Learnova & Co')
            ->and($values['Tổng số khóa học'])->toBe(1);
    } finally {
        $reader->close();
        unlink($path);
    }
});

test('dashboard report requires an authenticated admin', function (string $role) {
    $url = route('filament.admin.dashboard.report', ['format' => 'xlsx']);
    $this->get($url)->assertRedirect(route('filament.admin.auth.login'));
    $this->actingAs(User::factory()->create(['role' => $role]))->get($url)->assertForbidden();
})->with(['student', 'instructor']);

test('an admin can view the dashboard independently of permission to export its report', function (): void {
    Gate::define('export-dashboard-report', fn (User $user): bool => false);

    $this->actingAs(User::factory()->admin()->create())->get('/admin/admin-dashboard')
        ->assertOk()->assertDontSee('Xuất báo cáo tổng hợp');

    foreach (['xlsx', 'print'] as $format) {
        $this->get(route('filament.admin.dashboard.report', ['format' => $format]))->assertForbidden();
    }
});

test('dashboard report rejects invalid filters', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('filament.admin.dashboard.report', [
            'format' => 'print',
            'startDate' => '2025-02-10',
            'endDate' => '2025-02-09',
            'orderStatus' => 'unknown',
            'categoryId' => -1,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['endDate', 'orderStatus', 'categoryId']);
});

test('dashboard export validates calendar dates for both report formats', function (string $format, string $field, string $date): void {
    $this->travelTo('2028-03-01 12:00:00');

    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('filament.admin.dashboard.report', ['format' => $format, $field => $date]))
        ->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with(['print', 'xlsx'])->with([
    'invalid leap day' => ['startDate', '2027-02-29'],
    'future end' => ['endDate', '2028-03-02'],
]);

test('an invalid announcement sends no notifications and creates no audit entry', function (array $data, array $errors): void {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();

    Livewire::actingAs($admin)->test(AdminDashboard::class)
        ->callAction('createAnnouncement', data: $data)->assertHasFormErrors($errors);

    $this->assertDatabaseMissing('notifications', ['notifiable_type' => $student->getMorphClass(), 'notifiable_id' => $student->id]);
    $this->assertDatabaseMissing('audit_logs', ['actor_id' => $admin->id, 'action' => 'admin.announcement']);
})->with([
    'missing content' => [[], ['title' => 'required', 'message' => 'required']],
    'title too long' => [['title' => str_repeat('T', 151), 'message' => 'Thông báo'], ['title' => 'max']],
    'message too long' => [['title' => 'Thông báo', 'message' => str_repeat('a', 501)], ['message' => 'max']],
]);

test('kpi overview respects page filters for date range, order status, and category', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create(['role' => 'student']);

    $webCategoryId = DB::table('categories')->insertGetId([
        'name' => 'Web Dev',
        'slug' => 'web-dev-'.uniqid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $designCategoryId = DB::table('categories')->insertGetId([
        'name' => 'Design',
        'slug' => 'design-'.uniqid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $webCourseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $webCategoryId,
        'title' => 'Laravel Pro',
        'slug' => 'laravel-pro-'.uniqid(),
        'level' => 'beginner',
        'price' => 300000,
        'currency' => 'VND',
        'status' => 'draft',
        'created_at' => now()->subDays(5),
        'updated_at' => now()->subDays(5),
    ]);

    $designCourseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $designCategoryId,
        'title' => 'Figma Basics',
        'slug' => 'figma-basics-'.uniqid(),
        'level' => 'beginner',
        'price' => 500000,
        'currency' => 'VND',
        'status' => 'draft',
        'created_at' => now()->subDays(40),
        'updated_at' => now()->subDays(40),
    ]);

    $webRevisionId = CourseRevision::factory()->create([
        'course_id' => $webCourseId,
        'category_id' => $webCategoryId,
        'title' => 'Laravel Pro',
        'created_by' => $admin->id,
        'created_at' => now()->subDays(5),
    ])->id;

    $designRevisionId = CourseRevision::factory()->create([
        'course_id' => $designCourseId,
        'category_id' => $designCategoryId,
        'title' => 'Figma Basics',
        'created_by' => $admin->id,
        'created_at' => now()->subDays(40),
    ])->id;

    $webAt = now()->subDays(5)->startOfSecond();
    $designAt = now()->subDays(40)->startOfSecond();

    $webOrderId = DB::table('orders')->insertGetId([
        'user_id' => $student->id,
        'course_id' => $webCourseId,
        'instructor_id' => $admin->id,
        'purchased_revision_id' => $webRevisionId,
        'order_number' => 'ORDER-WEB-'.uniqid(),
        'checkout_key' => 'chk-web-'.uniqid(),
        'course_title' => 'Laravel Pro',
        'list_price' => 300000,
        'discount_amount' => 0,
        'amount' => 300000,
        'currency' => 'VND',
        'status' => 'pending',
        'expires_at' => $webAt->copy()->addHour(),
        'paid_at' => null,
        'created_at' => $webAt,
        'updated_at' => $webAt,
    ]);

    $designOrderId = DB::table('orders')->insertGetId([
        'user_id' => $student->id,
        'course_id' => $designCourseId,
        'instructor_id' => $admin->id,
        'purchased_revision_id' => $designRevisionId,
        'order_number' => 'ORDER-DESIGN-'.uniqid(),
        'checkout_key' => 'chk-design-'.uniqid(),
        'course_title' => 'Figma Basics',
        'list_price' => 500000,
        'discount_amount' => 0,
        'amount' => 500000,
        'currency' => 'VND',
        'status' => 'pending',
        'expires_at' => $designAt->copy()->addHour(),
        'paid_at' => null,
        'created_at' => $designAt,
        'updated_at' => $designAt,
    ]);

    $webPayment = Payment::factory()->create([
        'order_id' => $webOrderId,
        'amount' => 300000,
        'status' => 'succeeded',
        'provider_transaction_id' => 'VNPAY-TX-WEB-'.uniqid(),
        'verification_source' => 'ipn',
        'verified_at' => $webAt,
        'succeeded_at' => $webAt,
    ]);

    $designPayment = Payment::factory()->create([
        'order_id' => $designOrderId,
        'amount' => 500000,
        'status' => 'succeeded',
        'provider_transaction_id' => 'VNPAY-TX-DESIGN-'.uniqid(),
        'verification_source' => 'ipn',
        'verified_at' => $designAt,
        'succeeded_at' => $designAt,
    ]);

    DB::table('orders')->where('id', $webOrderId)->update([
        'status' => 'paid',
        'settled_payment_id' => $webPayment->id,
        'paid_at' => $webAt,
    ]);

    DB::table('orders')->where('id', $designOrderId)->update([
        'status' => 'paid',
        'settled_payment_id' => $designPayment->id,
        'paid_at' => $designAt,
    ]);

    DB::table('enrollments')->insert([
        [
            'user_id' => $student->id,
            'course_id' => $webCourseId,
            'enrolled_at' => $webAt,
            'created_at' => $webAt,
            'updated_at' => $webAt,
        ],
        [
            'user_id' => $admin->id,
            'course_id' => $designCourseId,
            'enrolled_at' => $designAt,
            'created_at' => $designAt,
            'updated_at' => $designAt,
        ],
    ]);

    $widget = new class extends AdminKpiOverview
    {
        public function exposeStats(): array
        {
            return $this->getStats();
        }
    };

    $widget->pageFilters = [
        'startDate' => now()->subDays(10)->toDateString(),
        'endDate' => now()->toDateString(),
        'orderStatus' => 'paid',
        'categoryId' => (string) $webCategoryId,
    ];

    $stats = $widget->exposeStats();

    $monthIndex = $webAt->isSameMonth(now()) ? 11 : 10;
    $expectedRevenue = $expectedEnrollments = array_fill(0, 12, 0.0);
    $expectedRevenue[$monthIndex] = 0.3;
    $expectedEnrollments[$monthIndex] = 1.0;
    expect($stats[0]->getValue())->toBe('300.000 ₫')
        ->and($stats[0]->getChart())->toBe($expectedRevenue)
        ->and($stats[1]->getChart())->toBe($expectedEnrollments)
        ->and($stats[1]->getValue())->toBe('1')
        ->and($stats[2]->getValue())->toBe('0');
});

test('all four dashboard trends load in four monthly aggregate queries', function (): void {
    $this->expectsDatabaseQueryCount(4);
    app(AdminDashboardMetrics::class)->monthlyCharts([]);
});

function dashboardPublishedCourse(int $price, ?Category $category = null): Course
{
    $course = Course::factory()
        ->for($category ?? Category::factory())
        ->create(['price' => $price]);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->saveOrFail();

    return $course;
}

function dashboardSettleOrder(Order $order): Payment
{
    $paidAt = $order->created_at;
    $payment = Payment::factory()->forOrder($order)->create([
        'status' => 'succeeded',
        'provider_transaction_id' => (string) Str::uuid(),
        'verification_source' => 'ipn',
        'verified_at' => $paidAt,
        'succeeded_at' => $paidAt,
    ]);
    $order->forceFill([
        'status' => 'paid',
        'settled_payment_id' => $payment->id,
        'paid_at' => $paidAt,
    ])->saveOrFail();

    return $payment;
}

test('an admin announcement reaches every existing account and records its author', function (): void {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    $instructor = User::factory()->instructor()->create();
    $deleted = User::factory()->create();
    $deleted->delete();

    Livewire::actingAs($admin)->test(AdminDashboard::class)
        ->callAction('createAnnouncement', data: ['title' => 'Lịch bảo trì', 'message' => 'Bảo trì lúc 20 giờ.'])
        ->assertNotified('Đã phát thông báo toàn sàn.');

    foreach ([$admin, $student, $instructor] as $recipient) {
        $message = $recipient->notifications()->sole()->data;
        expect($message['title'])->toBe('Lịch bảo trì')->and($message['body'])->toBe('Bảo trì lúc 20 giờ.');
    }
    expect($deleted->notifications()->exists())->toBeFalse();
    $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'admin.announcement']);
});
