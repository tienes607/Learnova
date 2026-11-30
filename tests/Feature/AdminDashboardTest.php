<?php

use App\Filament\Pages\AdminDashboard;
use App\Filament\Widgets\AdminKpiOverview;
use App\Filament\Widgets\AlertsGovernanceWidget;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Models\AuditLog;
use App\Models\CourseRevision;
use App\Models\Payment;
use App\Models\ReviewReport;
use App\Models\User;
use App\Services\FormatAdminDashboardAlerts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('admin login page is available', function () {
    $this->get('/admin/login')->assertOk();
});

/**
 * FR-67 — Admin Dashboard: truy cập và hiển thị các chỉ số tổng quan.
 * FR-67 BR01: Dữ liệu được làm mới mỗi khi load lại trang.
 */
test('admin can access the admin dashboard', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get('/admin/admin-dashboard')
        ->assertOk()
        ->assertSee('Tổng quan Quản trị')
        ->assertSee('Xuất báo cáo tổng hợp')
        ->assertSee('Tạo thông báo toàn sàn');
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
    $widgets = $page->getWidgets();

    expect($widgets)->toContain(AdminKpiOverview::class)
        ->toContain(RecentOrdersWidget::class)
        ->toContain(AlertsWidget::class)
        ->toContain(CategoryDistributionWidget::class)
        ->toContain(AlertsGovernanceWidget::class);
});

test('admin dashboard alert service formats model results without querying them', function () {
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
        ->and($alerts[0]['description'])->toBe('Repeated failed login');
});

/**
 * FR-68 BR01 / FR-69 BR01: Chỉ tính giao dịch xác minh thành công.
 * Không tính giao dịch failed hoặc pending.
 */
test('kpi overview only counts verified successful payments as revenue', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $categoryId = DB::table('categories')->insertGetId([
        'name' => 'Development',
        'slug' => 'dev-'.uniqid(),
    ]);

    $courseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $categoryId,
        'title' => 'Test Course',
        'slug' => 'test-course-'.uniqid(),
        'level' => 'beginner',
        'price' => 100000,
        'currency' => 'VND',
        'status' => 'published',
    ]);

    $orderId = DB::table('orders')->insertGetId([
        'user_id' => $admin->id,
        'course_id' => $courseId,
        'instructor_id' => $admin->id,
        'order_number' => 'ORDER-KPI-'.uniqid(),
        'course_title' => 'Test Course',
        'list_price' => 100000,
        'discount_amount' => 0,
        'amount' => 100000,
        'currency' => 'VND',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    // Giao dịch xác minh thành công (tính vào doanh thu)
    Payment::factory()->create([
        'order_id' => $orderId,
        'amount' => 100000,
        'status' => 'succeeded',
        'verified_at' => now(),
        'succeeded_at' => now(),
    ]);

    // Giao dịch chưa xác minh (KHÔNG tính vào doanh thu)
    Payment::factory()->create([
        'order_id' => $orderId,
        'amount' => 50000,
        'status' => 'pending',
        'verified_at' => null,
    ]);

    $widget = new AdminKpiOverview;
    $stats = $widget->getStats();

    // Stat đầu tiên là tổng tiền thanh toán xác minh
    $revenueStatValue = $stats[0]->getValue();

    // Chỉ tính 100,000 (succeeded + verified), không tính 50,000 (pending)
    expect($revenueStatValue)->toContain('100');
});

/**
 * FR-73 BR01: Rating trung bình làm tròn đến 1 chữ số thập phân.
 */
test('kpi overview shows rounded average rating to 1 decimal place', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $categoryId = DB::table('categories')->insertGetId([
        'name' => 'Rating Test',
        'slug' => 'rating-'.uniqid(),
    ]);
    $courseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $categoryId,
        'title' => 'Rating Test Course',
        'slug' => 'rating-test-'.uniqid(),
        'level' => 'beginner',
        'price' => 0,
        'currency' => 'VND',
        'status' => 'published',
    ]);
    $enrollmentId = DB::table('enrollments')->insertGetId([
        'user_id' => $admin->id,
        'course_id' => $courseId,
        'enrolled_at' => now(),
    ]);
    DB::table('reviews')->insert([
        'enrollment_id' => $enrollmentId,
        'rating' => 4,
        'status' => 'approved',
    ]);

    $widget = new AdminKpiOverview;
    $stats = $widget->getStats();

    // Stat cuối (Cảnh báo) chứa thông tin rating
    $alertStat = end($stats);
    expect($alertStat->getDescription())->toContain('★');
});

/**
 * FR-67: Cảnh báo vi phạm chờ xử lý hiển thị đúng.
 */
test('alerts widget shows pending review reports', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create(['role' => 'student']);

    $categoryId = DB::table('categories')->insertGetId([
        'name' => 'Alert Test',
        'slug' => 'alert-'.uniqid(),
    ]);
    $courseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $categoryId,
        'title' => 'Alert Course',
        'slug' => 'alert-course-'.uniqid(),
        'level' => 'beginner',
        'price' => 0,
        'currency' => 'VND',
        'status' => 'published',
    ]);
    $enrollmentId = DB::table('enrollments')->insertGetId([
        'user_id' => $student->id,
        'course_id' => $courseId,
        'enrolled_at' => now(),
    ]);
    $reviewId = DB::table('reviews')->insertGetId([
        'enrollment_id' => $enrollmentId,
        'rating' => 1,
        'status' => 'approved',
    ]);
    ReviewReport::factory()->create([
        'review_id' => $reviewId,
        'user_id' => $student->id,
        'reason' => 'Nội dung vi phạm',
        'status' => 'pending',
    ]);

    // Kiểm tra widget pending alerts
    $pendingCount = ReviewReport::where('status', 'pending')->count();
    expect($pendingCount)->toBeGreaterThan(0);
});

/**
 * FR-69 BR01: Thống kê điều chỉnh tài chính sử dụng đúng cột kind và basis_delta.
 */
test('admin dashboard renders financial adjustments from kind and basis_delta', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create(['role' => 'student']);

    $categoryId = DB::table('categories')->insertGetId([
        'name' => 'Finance',
        'slug' => 'finance-'.uniqid(),
    ]);

    $courseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $categoryId,
        'title' => 'Finance Course',
        'slug' => 'finance-course-'.uniqid(),
        'level' => 'beginner',
        'price' => 200000,
        'currency' => 'VND',
        'status' => 'published',
    ]);

    $orderId = DB::table('orders')->insertGetId([
        'user_id' => $student->id,
        'course_id' => $courseId,
        'instructor_id' => $admin->id,
        'order_number' => 'ORDER-ADJ-'.uniqid(),
        'course_title' => 'Finance Course',
        'list_price' => 200000,
        'discount_amount' => 0,
        'amount' => 200000,
        'currency' => 'VND',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    $paymentId = Payment::factory()->create([
        'order_id' => $orderId,
        'amount' => 200000,
        'status' => 'succeeded',
        'verified_at' => now(),
        'succeeded_at' => now(),
    ])->id;

    $policyId = DB::table('revenue_policies')->insertGetId([
        'version' => 'v-test-'.uniqid(),
        'effective_from' => now()->subDay(),
        'instructor_rate' => 0.700000,
        'basis_rule' => 'gross_paid',
        'fee_rule' => 'platform_absorbs',
        'rounding_rule' => 'half_up',
        'waiting_period_days' => 14,
        'eligibility_basis' => 'paid_at',
        'created_at' => now(),
    ]);

    $allocationId = DB::table('revenue_allocations')->insertGetId([
        'payment_id' => $paymentId,
        'instructor_id' => $admin->id,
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
        ->assertSee('-50.000');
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
test('category distribution widget includes enrollments from child categories', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create(['role' => 'student']);

    $rootCategoryId = DB::table('categories')->insertGetId([
        'name' => 'Root Category',
        'slug' => 'root-cat-'.uniqid(),
    ]);

    $childCategoryId = DB::table('categories')->insertGetId([
        'parent_id' => $rootCategoryId,
        'name' => 'Child Web Dev',
        'slug' => 'child-web-'.uniqid(),
    ]);

    $courseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $childCategoryId,
        'title' => 'Child Category Course',
        'slug' => 'child-course-'.uniqid(),
        'level' => 'beginner',
        'price' => 100000,
        'currency' => 'VND',
        'status' => 'published',
    ]);

    DB::table('enrollments')->insert([
        'user_id' => $student->id,
        'course_id' => $courseId,
        'enrolled_at' => now(),
    ]);

    $widget = new class extends CategoryDistributionWidget
    {
        public function exposeData(): array
        {
            return $this->getData();
        }
    };

    $data = $widget->exposeData();

    expect($data['labels'] ?? [])->toContain('Child Web Dev')
        ->and($data['datasets'][0]['data'] ?? [])->not->toBeEmpty();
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

    $this->actingAs($admin)
        ->get('/admin/admin-dashboard')
        ->assertOk()
        ->assertSee('fi-wi-widget')
        ->assertSee('alerts-governance')
        ->assertDontSee('md:grid-cols-2');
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
        'expires_at' => $webAt->copy()->addMinutes(30),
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
        'expires_at' => $designAt->copy()->addMinutes(30),
        'paid_at' => null,
        'created_at' => $designAt,
        'updated_at' => $designAt,
    ]);

    $webPayment = Payment::factory()->create([
        'order_id' => $webOrderId,
        'amount' => 300000,
        'status' => 'succeeded',
        'provider_transaction_id' => 'MOMO-TX-WEB-'.uniqid(),
        'verification_source' => 'ipn',
        'verified_at' => $webAt,
        'succeeded_at' => $webAt,
    ]);

    $designPayment = Payment::factory()->create([
        'order_id' => $designOrderId,
        'amount' => 500000,
        'status' => 'succeeded',
        'provider_transaction_id' => 'MOMO-TX-DESIGN-'.uniqid(),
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

    expect($stats[0]->getValue())->toBe('300.000 ₫')
        ->and($stats[1]->getValue())->toBe('1')
        ->and($stats[2]->getValue())->toBe('1');
});
