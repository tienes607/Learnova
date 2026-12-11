<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\FinancialAdjustment;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\LessonProgress;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\Payout;
use App\Models\PayoutItem;
use App\Models\RevenueAllocation;
use App\Models\RevenuePolicy;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\Section;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LearnovaDemoSeeder extends Seeder
{
    private const MARKER = 'learnova-demo-v2:complete';

    private const LEGACY_MARKER = 'learnova-demo-v1:complete';

    private CarbonImmutable $now;

    private CarbonImmutable $periodStart;

    private User $admin;

    /** @var list<string> */
    private array $newFiles = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Learnova demo data is restricted to local/testing environments.');
        }

        $this->now = CarbonImmutable::now()->setMonth(10)->endOfMonth()->setTime(23, 59, 59);
        $this->periodStart = $this->now->startOfMonth()->subMonths(11);
        $this->newFiles = [];

        try {
            DB::transaction(function (): void {
                if (AuditLog::where('idempotency_key', self::MARKER)->exists()) {
                    $this->seedMissingPayoutAccounts();

                    return;
                }

                $legacyDemoExists = AuditLog::where('idempotency_key', self::LEGACY_MARKER)->exists();
                if (! $legacyDemoExists && RevenuePolicy::exists()) {
                    throw new RuntimeException('Demo seeding requires no existing revenue policy; it will not introduce overlapping policies.');
                }

                if ($legacyDemoExists) {
                    $this->admin = User::where('email', 'admin@learnova.test')->firstOrFail();
                    $policy = RevenuePolicy::query()->firstOrFail();
                    $policy->effective_from = $this->periodStart;
                    $policy->saveOrFail();
                    User::whereIn('email', ['admin@learnova.test', 'minh@learnova.test', 'linh@learnova.test'])
                        ->update(['created_at' => $this->periodStart, 'email_verified_at' => $this->periodStart]);
                    $instructors = User::whereIn('email', ['minh@learnova.test', 'linh@learnova.test'])->orderBy('id')->get()->all();
                    if (count($instructors) !== 2) {
                        throw new RuntimeException('The existing Learnova demo is incomplete and cannot be extended safely.');
                    }
                    Category::whereIn('slug', ['demo-ky-nang-so', 'demo-lap-trinh-web', 'demo-thiet-ke', 'demo-cong-cu'])
                        ->update(['created_at' => $this->periodStart]);
                } else {
                    $emails = ['admin@learnova.test', 'minh@learnova.test', 'linh@learnova.test'];
                    foreach (range(1, 8) as $number) {
                        $emails[] = 'student'.$number.'@learnova.test';
                    }
                    if (User::withTrashed()->whereIn('email', $emails)->exists()) {
                        throw new RuntimeException('Reserved demo accounts already exist without the completion marker; no data was overwritten.');
                    }

                    $created = $this->periodStart;
                    $this->admin = User::factory()->admin()->create(['name' => 'Quản trị Learnova Demo', 'email' => $emails[0], 'created_at' => $created, 'email_verified_at' => $created]);
                    $minh = User::factory()->instructor()->create(['name' => 'Nguyễn Hoàng Minh', 'email' => $emails[1], 'experience' => 'Phát triển ứng dụng web PHP và Laravel.', 'created_at' => $created, 'email_verified_at' => $created]);
                    $linh = User::factory()->instructor()->create(['name' => 'Trần Ngọc Linh', 'email' => $emails[2], 'experience' => 'Thiết kế sản phẩm số và giao diện người dùng.', 'created_at' => $created, 'email_verified_at' => $created]);
                    $students = [];
                    $names = ['Lê Minh Anh', 'Phạm Quốc Bảo', 'Nguyễn Thu Hà', 'Võ Gia Huy', 'Trần Khánh Vy', 'Đặng Đức Nam', 'Bùi Phương Thảo', 'Hoàng Hải Đăng'];
                    foreach ($names as $index => $name) {
                        $students[] = User::factory()->create(['name' => $name, 'email' => 'student'.($index + 1).'@learnova.test', 'created_at' => $created, 'email_verified_at' => $created]);
                    }

                    $root = Category::factory()->create(['name' => 'Kỹ năng số', 'slug' => 'demo-ky-nang-so', 'description' => 'Danh mục học tập thực hành.', 'created_at' => $created]);
                    $web = Category::factory()->for($root, 'parent')->create(['name' => 'Lập trình Web', 'slug' => 'demo-lap-trinh-web', 'created_at' => $created]);
                    $design = Category::factory()->for($root, 'parent')->create(['name' => 'Thiết kế giao diện', 'slug' => 'demo-thiet-ke', 'created_at' => $created]);
                    $tools = Category::factory()->for($root, 'parent')->create(['name' => 'Công cụ lập trình', 'slug' => 'demo-cong-cu', 'created_at' => $created]);

                    $policy = $this->record(RevenuePolicy::class, [
                        'version' => ((int) RevenuePolicy::max('version')) + 1,
                        'effective_from' => $this->periodStart, 'instructor_rate' => '0.700000',
                        'basis_rule' => 'net_paid_before_gateway_fee', 'fee_bearer' => 'platform',
                        'fee_rule' => 'platform_absorbs_gateway_fee', 'rounding_rule' => 'half_up_instructor_remainder_platform',
                        'waiting_period_days' => 7, 'eligibility_basis' => 'payment_verified_at',
                        'approved_by' => $this->admin->id, 'approved_at' => $this->periodStart, 'created_at' => $this->periodStart,
                    ]);
                    $this->audit('policy.approved', ['policy_id' => $policy->id], $policy->approved_at);

                    $laravel = $this->course($minh, $web, 'Laravel: xây dựng website bán khóa học', 'demo-laravel', 599000, 499000, ['MVC và định tuyến', 'Eloquent và dữ liệu'], true);
                    $figma = $this->course($linh, $design, 'Figma: thiết kế giao diện từ ý tưởng', 'demo-figma', 399000, 349000, ['Tư duy giao diện', 'Thiết kế màn hình'], true);
                    $git = $this->course($minh, $tools, 'Git cơ bản dành cho người mới', 'demo-git', 0, null, ['Làm quen Git', 'Làm việc nhóm'], true);
                    $this->course($minh, $web, 'SQL thực hành cho lập trình viên', 'demo-sql', 299000, null, ['Truy vấn cơ bản', 'Quan hệ dữ liệu'], false);

                    $revision = CourseRevision::factory()->for($laravel)->create([
                        'version_no' => 2, 'source_edit_version' => 2,
                        'title' => 'Laravel: bổ sung bài tập tối ưu truy vấn',
                        'content_snapshot' => $this->snapshot($laravel), 'created_at' => $this->now->subDay(),
                    ]);
                    $laravel->content_version = 2;
                    $laravel->title = $revision->title;
                    $laravel->saveOrFail();
                    $submission = $this->record(CourseSubmission::class, ['course_id' => $laravel->id, 'revision_id' => $revision->id, 'submitted_by' => $minh->id, 'submitted_at' => $this->now->subDay(), 'created_at' => $this->now->subDay()]);
                    $this->audit('course.submitted', ['course_id' => $laravel->id, 'submission_id' => $submission->id, 'revision_id' => $revision->id], $submission->submitted_at, $minh);

                    $older = $this->purchase($students[0], $laravel, $policy, $this->now->subDays(14));
                    $this->purchase($students[1], $figma, $policy, $this->now->subDays(12));
                    $this->purchase($students[2], $laravel, $policy, $this->now->subDays(2));
                    $this->grant($students[3], $git, null, $this->now->subDays(5));
                    $revoked = $this->grant($students[4], $git, null, $this->now->subDays(3));
                    $revoked->revoked_at = $this->now->subDay();
                    $revoked->revoked_by = $this->admin->id;
                    $revoked->revocation_reason = 'Tình huống demo: thu hồi quyền do vi phạm quy định.';
                    $revoked->saveOrFail();
                    $this->audit('grant.revoked', ['grant_id' => $revoked->id, 'enrollment_id' => $revoked->enrollment_id], $revoked->revoked_at);

                    $this->unsettled($students[5], $laravel, 'failed', $this->now->subDays(1));
                    $this->unsettled($students[6], $figma, 'late', $this->now->subDays(1));
                    $this->unsettled($students[7], $laravel, 'pending', $this->now->subMinutes(30));
                    $this->payout($older, 1);
                    $instructors = [$minh, $linh];
                }

                $this->seedYearlyActivity($policy, $instructors);
                $this->seedMissingPayoutAccounts();
                $this->record(AuditLog::class, ['actor_id' => $this->admin->id, 'subject_user_id' => $this->admin->id, 'action' => 'demo.seeded', 'idempotency_key' => self::MARKER, 'occurred_at' => $this->now]);
            });
        } catch (Throwable $exception) {
            foreach ($this->newFiles as $key) {
                Storage::disk('local')->delete($key);
            }
            throw $exception;
        }
    }

    private function seedMissingPayoutAccounts(): void
    {
        $emails = ['minh@learnova.test', 'linh@learnova.test'];
        foreach (range(1, 5) as $number) {
            $emails[] = "mentor{$number}@learnova.test";
        }

        $instructors = User::query()->where('role', 'instructor')
            ->whereIn('email', $emails)->whereNull('payout_account')->lockForUpdate()->get();

        foreach ($instructors as $instructor) {
            $instructor->payout_account = [
                'bank_name' => 'Ngân hàng minh họa',
                'account_number' => sprintf('0000%08d', $instructor->id),
                'account_holder' => $instructor->name,
                'registration_id' => (string) Str::uuid(),
            ];
            $instructor->saveOrFail();
        }
    }

    /**
     * @param  list<User>  $instructors
     */
    private function seedYearlyActivity(RevenuePolicy $policy, array $instructors): void
    {
        $root = Category::where('slug', 'demo-ky-nang-so')->firstOrFail();
        $categoryPlans = [
            ['name' => 'Phân tích dữ liệu', 'slug' => 'demo-phan-tich-du-lieu', 'month' => 0],
            ['name' => 'Marketing số', 'slug' => 'demo-marketing-so', 'month' => 2],
            ['name' => 'Sản phẩm số', 'slug' => 'demo-san-pham-so', 'month' => 4],
            ['name' => 'Văn phòng hiện đại', 'slug' => 'demo-van-phong', 'month' => 6],
            ['name' => 'Phát triển giao diện', 'slug' => 'demo-frontend', 'month' => 8],
            ['name' => 'An toàn thông tin', 'slug' => 'demo-an-toan-thong-tin', 'month' => 10],
        ];
        $categories = Category::whereIn('slug', ['demo-lap-trinh-web', 'demo-thiet-ke', 'demo-cong-cu'])->get()->all();
        foreach ($categoryPlans as $plan) {
            $createdAt = $this->periodStart->addMonths($plan['month']);
            $categories[] = Category::factory()->for($root, 'parent')->create([
                'name' => $plan['name'],
                'slug' => $plan['slug'],
                'created_at' => $createdAt,
            ]);
        }

        $mentorPlans = [
            ['name' => 'Lê Hoàng Phúc', 'email' => 'mentor1@learnova.test', 'experience' => 'Phân tích dữ liệu và xây dựng báo cáo quản trị.', 'month' => 0],
            ['name' => 'Phạm Ngọc Mai', 'email' => 'mentor2@learnova.test', 'experience' => 'Phát triển sản phẩm số và nghiên cứu người dùng.', 'month' => 3],
            ['name' => 'Đỗ Minh Quân', 'email' => 'mentor3@learnova.test', 'experience' => 'Tự động hóa quy trình và nền tảng đám mây.', 'month' => 5],
            ['name' => 'Nguyễn Bảo Trâm', 'email' => 'mentor4@learnova.test', 'experience' => 'Tiếp thị nội dung và tăng trưởng sản phẩm.', 'month' => 7],
            ['name' => 'Võ Thành Đạt', 'email' => 'mentor5@learnova.test', 'experience' => 'Bảo mật ứng dụng và thiết kế hệ thống.', 'month' => 9],
        ];
        foreach ($mentorPlans as $plan) {
            $createdAt = $this->periodStart->addMonths($plan['month']);
            $instructors[] = User::factory()->instructor()->create([
                'name' => $plan['name'],
                'email' => $plan['email'],
                'experience' => $plan['experience'],
                'created_at' => $createdAt,
                'email_verified_at' => $createdAt,
            ]);
        }

        $registrationCounts = [10, 12, 11, 15, 14, 18, 16, 20, 19, 24, 22, 30];
        $salesCounts = [3, 4, 5, 6, 7, 9, 8, 11, 10, 14, 16, 20];
        $unsettledCounts = [1, 1, 2, 1, 2, 1, 2, 2, 2, 3, 3, 4];
        $monthlyStudents = [];
        $studentNumber = 0;
        $studentNames = ['Lê Minh Anh', 'Phạm Quốc Bảo', 'Nguyễn Thu Hà', 'Võ Gia Huy', 'Trần Khánh Vy', 'Đặng Đức Nam', 'Bùi Phương Thảo', 'Hoàng Hải Đăng', 'Đỗ Quỳnh Trang', 'Nguyễn Đức Minh', 'Phan Ngọc Linh', 'Trần Gia Bảo'];

        foreach ($registrationCounts as $monthIndex => $registrationCount) {
            $monthStart = $this->periodStart->addMonths($monthIndex);
            $monthlyStudents[$monthIndex] = [];
            for ($index = 0; $index < $registrationCount; $index++) {
                $createdAt = $monthStart->addDays($index % 7)->setTime(8 + ($index % 10), 0);
                $studentNumber++;
                $name = $studentNames[($studentNumber - 1) % count($studentNames)];
                $monthlyStudents[$monthIndex][] = User::factory()->create([
                    'name' => $name.' '.$studentNumber,
                    'email' => sprintf('yearly-student-%03d@learnova.test', $studentNumber),
                    'created_at' => $createdAt,
                    'email_verified_at' => $createdAt,
                ]);
            }
        }

        $monthlyCoursePlans = [
            [
                ['title' => 'Excel nâng cao: báo cáo và dashboard', 'slug' => 'yearly-excel-dashboard', 'price' => 329000, 'sale' => 279000, 'sections' => ['Hàm và dữ liệu', 'Báo cáo trực quan']],
            ],
            [
                ['title' => 'PHP 8 thực hành qua dự án nhỏ', 'slug' => 'yearly-php-project', 'price' => 449000, 'sale' => 399000, 'sections' => ['Nền tảng PHP', 'Xây dựng ứng dụng']],
            ],
            [
                ['title' => 'Figma UI kit và thiết kế hệ thống', 'slug' => 'yearly-figma-ui-kit', 'price' => 499000, 'sale' => 429000, 'sections' => ['Thành phần giao diện', 'Quy tắc thiết kế']],
                ['title' => 'UX research: phỏng vấn và kiểm thử', 'slug' => 'yearly-ux-research', 'price' => 359000, 'sale' => null, 'sections' => ['Lập kế hoạch nghiên cứu', 'Tổng hợp phát hiện']],
            ],
            [
                ['title' => 'SQL từ truy vấn đến tối ưu dữ liệu', 'slug' => 'yearly-sql-optimization', 'price' => 399000, 'sale' => 349000, 'sections' => ['Truy vấn nhiều bảng', 'Tối ưu và chỉ mục']],
            ],
            [
                ['title' => 'Laravel API và xác thực ứng dụng', 'slug' => 'yearly-laravel-api', 'price' => 649000, 'sale' => 579000, 'sections' => ['Thiết kế API', 'Xác thực và phân quyền']],
                ['title' => 'REST API: kiểm thử và tài liệu hóa', 'slug' => 'yearly-rest-api-testing', 'price' => 429000, 'sale' => null, 'sections' => ['Kiểm thử hợp đồng', 'Tài liệu hóa API']],
            ],
            [
                ['title' => 'Python phân tích dữ liệu kinh doanh', 'slug' => 'yearly-python-business-data', 'price' => 549000, 'sale' => 479000, 'sections' => ['Làm sạch dữ liệu', 'Phân tích và biểu đồ']],
            ],
            [
                ['title' => 'Content marketing cho thương hiệu mới', 'slug' => 'yearly-content-marketing', 'price' => 379000, 'sale' => 329000, 'sections' => ['Chiến lược nội dung', 'Lịch xuất bản']],
                ['title' => 'SEO thực hành cho website nhỏ', 'slug' => 'yearly-seo-practice', 'price' => 429000, 'sale' => 369000, 'sections' => ['Nghiên cứu từ khóa', 'Đo lường hiệu quả']],
            ],
            [
                ['title' => 'Git và quy trình làm việc nhóm', 'slug' => 'yearly-git-teamwork', 'price' => 299000, 'sale' => 249000, 'sections' => ['Nhánh và hợp nhất', 'Review và phát hành']],
                ['title' => 'Docker cho môi trường phát triển', 'slug' => 'yearly-docker-development', 'price' => 469000, 'sale' => 419000, 'sections' => ['Container cơ bản', 'Môi trường nhiều dịch vụ']],
            ],
            [
                ['title' => 'Thiết kế giao diện đáp ứng trên web', 'slug' => 'yearly-responsive-web-design', 'price' => 459000, 'sale' => 399000, 'sections' => ['Bố cục linh hoạt', 'Thiết kế nhiều kích thước']],
                ['title' => 'Accessibility: giao diện dễ tiếp cận', 'slug' => 'yearly-accessible-interfaces', 'price' => 349000, 'sale' => null, 'sections' => ['Nội dung dễ đọc', 'Điều hướng bằng bàn phím']],
            ],
            [
                ['title' => 'JavaScript hiện đại và xử lý bất đồng bộ', 'slug' => 'yearly-modern-javascript', 'price' => 529000, 'sale' => 469000, 'sections' => ['ES modules', 'Promise và API']],
            ],
            [
                ['title' => 'Quản lý sản phẩm số từ ý tưởng đến phát hành', 'slug' => 'yearly-product-management', 'price' => 599000, 'sale' => 529000, 'sections' => ['Khám phá vấn đề', 'Ưu tiên và đo lường']],
                ['title' => 'Agile planning cho nhóm nhỏ', 'slug' => 'yearly-agile-planning', 'price' => 399000, 'sale' => 349000, 'sections' => ['Lập kế hoạch sprint', 'Theo dõi tiến độ']],
                ['title' => 'Từ phản hồi người dùng đến roadmap', 'slug' => 'yearly-product-roadmap', 'price' => 429000, 'sale' => null, 'sections' => ['Phân nhóm phản hồi', 'Xây dựng roadmap']],
            ],
            [
                ['title' => 'AI tạo sinh trong quy trình học tập', 'slug' => 'yearly-generative-ai-learning', 'price' => 499000, 'sale' => 429000, 'sections' => ['Đặt câu hỏi hiệu quả', 'Đánh giá đầu ra']],
                ['title' => 'Prompt workflow cho công việc văn phòng', 'slug' => 'yearly-prompt-workflow', 'price' => 329000, 'sale' => 279000, 'sections' => ['Mẫu prompt hữu ích', 'Tự động hóa tác vụ']],
                ['title' => 'Bảo mật dữ liệu cá nhân trên môi trường số', 'slug' => 'yearly-data-safety', 'price' => 359000, 'sale' => null, 'sections' => ['Quản lý thông tin cá nhân', 'Nhận diện rủi ro']],
            ],
        ];
        $monthlyPublishedCourses = [];

        foreach ($monthlyCoursePlans as $monthIndex => $plans) {
            $monthStart = $this->periodStart->addMonths($monthIndex);
            $monthlyPublishedCourses[$monthIndex] = [];
            foreach ($plans as $courseIndex => $plan) {
                $createdAt = $monthStart->addDays(1 + ($courseIndex * 2));
                $availableInstructors = array_values(array_filter(
                    $instructors,
                    fn (User $instructor): bool => $instructor->created_at->lessThanOrEqualTo($createdAt),
                ));
                $availableCategories = array_values(array_filter(
                    $categories,
                    fn (Category $category): bool => $category->created_at->lessThanOrEqualTo($createdAt),
                ));
                $instructor = $availableInstructors[($monthIndex + $courseIndex) % count($availableInstructors)];
                $category = $availableCategories[($monthIndex + $courseIndex) % count($availableCategories)];
                $monthlyPublishedCourses[$monthIndex][] = $this->course(
                    $instructor,
                    $category,
                    $plan['title'],
                    $plan['slug'],
                    $plan['price'],
                    $plan['sale'],
                    $plan['sections'],
                    true,
                    $createdAt,
                );
            }
        }

        $workflowPlans = [
            ['month' => 1, 'status' => 'pending', 'title' => 'Node.js nhập môn qua bài tập', 'slug' => 'yearly-nodejs-submission'],
            ['month' => 4, 'status' => 'rejected', 'title' => 'Thiết kế thương hiệu cho ứng dụng', 'slug' => 'yearly-branding-submission'],
            ['month' => 7, 'status' => 'pending', 'title' => 'Quản trị dự án phần mềm', 'slug' => 'yearly-project-submission'],
            ['month' => 10, 'status' => 'rejected', 'title' => 'Phân tích dữ liệu với bảng tính', 'slug' => 'yearly-spreadsheet-submission'],
        ];
        foreach ($workflowPlans as $plan) {
            $monthStart = $this->periodStart->addMonths($plan['month']);
            $createdAt = $monthStart->addDays(8);
            $availableInstructors = array_values(array_filter(
                $instructors,
                fn (User $instructor): bool => $instructor->created_at->lessThanOrEqualTo($createdAt),
            ));
            $availableCategories = array_values(array_filter(
                $categories,
                fn (Category $category): bool => $category->created_at->lessThanOrEqualTo($createdAt),
            ));
            $instructor = $availableInstructors[$plan['month'] % count($availableInstructors)];
            $category = $availableCategories[$plan['month'] % count($availableCategories)];
            $this->course(
                $instructor,
                $category,
                $plan['title'],
                $plan['slug'],
                399000,
                null,
                ['Kiến thức nền tảng', 'Bài tập và đánh giá'],
                false,
                $createdAt,
                $plan['status'],
            );
        }

        $comments = [
            'Bài giảng có ví dụ sát thực tế, tôi đã áp dụng được vào công việc ngay trong tuần đầu.',
            'Nội dung chia nhỏ hợp lý; phần bài tập giúp tôi tự tin hơn khi làm dự án cá nhân.',
            'Khóa học rõ ràng và dễ theo dõi, mong có thêm một số tình huống nâng cao.',
            'Tôi thích cách giảng viên giải thích từng bước và chỉ ra lỗi thường gặp.',
            'Tài liệu hữu ích, phần thực hành hơi nhanh nhưng tổng thể rất đáng học.',
            'Sau khóa học tôi đã hoàn thành được sản phẩm đầu tiên và hiểu rõ quy trình hơn.',
            'Ví dụ phong phú, giao diện bài học dễ xem trên cả điện thoại lẫn máy tính.',
            'Một vài bài cần cập nhật thêm nhưng kiến thức nền tảng được trình bày rất tốt.',
        ];
        $ratings = [5, 4, 5, 3, 5, 4, 2, 5, 1, 4, 5, 3];
        $monthlyAllocations = [];
        $freeCourse = Course::where('slug', 'demo-git')->firstOrFail();

        foreach ($salesCounts as $monthIndex => $salesCount) {
            $monthStart = $this->periodStart->addMonths($monthIndex);
            $availableCourses = [];
            for ($availableMonth = 0; $availableMonth <= $monthIndex; $availableMonth++) {
                $availableCourses = array_merge($availableCourses, $monthlyPublishedCourses[$availableMonth]);
            }

            $monthlyAllocations[$monthIndex] = [];
            for ($saleIndex = 0; $saleIndex < $salesCount; $saleIndex++) {
                $course = $availableCourses[($monthIndex * 3 + $saleIndex) % count($availableCourses)];
                $student = $monthlyStudents[$monthIndex][$saleIndex];
                $purchaseDay = $saleIndex === 0
                    ? 10 + ($monthIndex % 3)
                    : 10 + (($saleIndex * 7 + $monthIndex * 3) % 18);
                $purchaseTime = $monthStart->addDays($purchaseDay)->setTime(9 + ($saleIndex % 9), 15);
                $rating = $ratings[($monthIndex + $saleIndex) % count($ratings)];
                $reportStatus = match (($monthIndex + ($saleIndex * 2)) % 11) {
                    0 => 'pending',
                    5 => 'resolved',
                    8 => 'dismissed',
                    default => null,
                };
                $reviewStatus = $rating === 1 && $monthIndex % 2 === 0 ? 'hidden' : 'published';
                $allocation = $this->purchase(
                    $student,
                    $course,
                    $policy,
                    $purchaseTime,
                    $rating,
                    $comments[($monthIndex + $saleIndex) % count($comments)],
                    $reportStatus,
                    1 + (($monthIndex + $saleIndex) % 3),
                    $reviewStatus,
                );
                $monthlyAllocations[$monthIndex][] = $allocation;
            }

            $unsettledCount = $unsettledCounts[$monthIndex];
            for ($unsettledIndex = 0; $unsettledIndex < $unsettledCount; $unsettledIndex++) {
                $course = $availableCourses[($monthIndex + $unsettledIndex) % count($availableCourses)];
                $scenario = $monthIndex === 11 && $unsettledIndex === $unsettledCount - 1
                    ? 'pending'
                    : (($monthIndex + $unsettledIndex) % 3 === 0 ? 'late' : 'failed');
                $eventTime = $scenario === 'pending'
                    ? $this->now->subMinutes(30)
                    : $monthStart->addDays(12 + (($unsettledIndex * 5) % 14))->setTime(13 + $unsettledIndex, 30);
                $student = $monthlyStudents[$monthIndex][$salesCount + $unsettledIndex];
                $this->unsettled($student, $course, $scenario, $eventTime);
            }

            if ($monthIndex % 3 === 2) {
                $student = $monthlyStudents[$monthIndex][$salesCount + $unsettledCount];
                $this->grant(
                    $student,
                    $freeCourse,
                    null,
                    $monthStart->addDays(24)->setTime(10, 0),
                    3 + ($monthIndex % 3),
                    'Khóa học miễn phí có ví dụ dễ làm theo và giúp tôi hệ thống lại kiến thức nền.',
                    'pending',
                    2,
                );
            }

            $this->payout($monthlyAllocations[$monthIndex][0], $monthIndex + 2);
        }
    }

    /** @param list<string> $sectionTitles */
    private function course(User $instructor, Category $category, string $title, string $slug, int $price, ?int $sale, array $sectionTitles, bool $publish, ?CarbonImmutable $createdAt = null, ?string $submissionStatus = null): Course
    {
        $created = $createdAt ?? $this->periodStart;
        $course = Course::factory()->for($instructor, 'instructor')->for($category)->create(['title' => $title, 'slug' => $slug, 'price' => $price, 'sale_price' => $sale, 'created_at' => $created]);
        foreach ($sectionTitles as $index => $sectionTitle) {
            $section = Section::factory()->for($course)->create(['title' => $sectionTitle, 'order_index' => $index + 1, 'created_at' => $created]);
            foreach (['Khái niệm và ví dụ', 'Thực hành từng bước', 'Bài tập tự luyện'] as $position => $lessonTitle) {
                $lesson = Lesson::factory()->for($section)->create([
                    'title' => $sectionTitle.' — '.$lessonTitle, 'order_index' => $position + 1,
                    'content' => "## {$lessonTitle}\n\nMục tiêu: vận dụng {$sectionTitle}.\n\n1. Đọc ví dụ.\n2. Tự thực hiện và kiểm tra kết quả.\n3. Ghi lại điều đã học.\n\nĐây là nội dung minh họa; không thay thế video bài giảng thật.",
                    'created_at' => $created,
                ]);
                if ($position === 0) {
                    $bytes = "# {$title}\n\nTài liệu demo: {$sectionTitle}.\n\nHoàn thành bài tập và tự kiểm tra trước khi đánh dấu hoàn thành.\n";
                    $asset = $this->file($bytes);
                    $this->record(LessonAsset::class, ['lesson_id' => $lesson->id, 'kind' => 'document', 'storage_disk' => 'local', 'object_key' => $asset['key'], 'original_name' => 'bai-tap.md', 'mime_type' => 'text/markdown', 'size_bytes' => strlen($bytes), 'sha256' => $asset['hash'], 'order_index' => 1, 'created_at' => $created]);
                }
            }
        }
        if ($publish || $submissionStatus !== null) {
            $submitted = $created->addDays(5);
            $approved = $submitted->addDay();
            $revision = CourseRevision::factory()->for($course)->create(['content_snapshot' => $this->snapshot($course), 'created_at' => $submitted]);
            $status = $publish ? 'approved' : $submissionStatus;
            $attributes = ['course_id' => $course->id, 'revision_id' => $revision->id, 'submitted_by' => $instructor->id, 'status' => $status, 'submitted_at' => $submitted, 'created_at' => $submitted];
            if ($publish || $status === 'rejected') {
                $attributes['reviewed_by'] = $this->admin->id;
                $attributes['reviewed_at'] = $approved;
            }
            if ($status === 'rejected') {
                $attributes['reason'] = 'Bản gửi demo cần bổ sung mục tiêu học tập và ví dụ thực hành rõ hơn.';
            }
            $submission = $this->record(CourseSubmission::class, $attributes);
            $context = ['course_id' => $course->id, 'revision_id' => $revision->id, 'submission_id' => $submission->id];
            $this->audit('course.submitted', $context, $submitted, $instructor);
            if ($publish) {
                $course->published_revision_id = $revision->id;
                $course->status = 'published';
                $course->published_at = $approved;
                $course->saveOrFail();
                $this->audit('course.approved', $context, $approved);
                $this->audit('course.published', $context, $approved);
            } elseif ($status === 'rejected') {
                $this->audit('course.rejected', $context, $approved);
            }
        }

        return $course;
    }

    /** @return array<string, mixed> */
    private function snapshot(Course $course): array
    {
        $sections = $course->sections()->with(['lessons' => fn ($query) => $query->orderBy('order_index'), 'lessons.assets' => fn ($query) => $query->orderBy('order_index')])->orderBy('order_index')->get();

        return [
            'schema_version' => 1, 'short_description' => $course->short_description,
            'description' => $course->description, 'objectives' => $course->objectives, 'prerequisites' => $course->prerequisites,
            'sections' => $sections->map(fn (Section $section): array => [
                'section_id' => (string) $section->id, 'title' => $section->title, 'description' => $section->description, 'order_index' => $section->order_index,
                'lessons' => $section->lessons->map(fn (Lesson $lesson): array => [
                    'lesson_id' => (string) $lesson->id, 'title' => $lesson->title, 'content' => $lesson->content,
                    'media_type' => $lesson->media_type, 'duration' => $lesson->duration, 'order_index' => $lesson->order_index,
                    'assets' => $lesson->assets->map(fn (LessonAsset $asset): array => ['asset_id' => (string) $asset->id] + $asset->only(['kind', 'storage_disk', 'object_key', 'object_version', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'order_index']))->all(),
                ])->all(),
            ])->all(),
        ];
    }

    private function purchase(
        User $student,
        Course $course,
        RevenuePolicy $policy,
        CarbonImmutable $time,
        int $rating = 5,
        ?string $comment = null,
        ?string $reportStatus = null,
        int $progressCount = 2,
        ?string $reviewStatus = null,
    ): RevenueAllocation {
        $order = Order::factory()->forCourse($course, $student)->create(['created_at' => $time]);
        $paid = $time->addMinutes(5);
        $payment = Payment::factory()->forOrder($order)->create(['status' => 'succeeded', 'provider_transaction_id' => 'DEMO-TXN-'.$order->id, 'verified_at' => $paid, 'succeeded_at' => $paid, 'provider_paid_at' => $paid, 'verification_source' => 'ipn', 'created_at' => $time]);
        $order->status = 'paid';
        $order->settled_payment_id = $payment->id;
        $order->paid_at = $paid;
        $order->saveOrFail();
        $this->notification($payment, $paid, true);
        $this->audit('order.settled', ['order_id' => $order->id, 'payment_id' => $payment->id], $paid);
        $this->grant($student, $course, $payment, $paid, $rating, $comment, $reportStatus, $progressCount, $reviewStatus);
        $basis = (int) $order->amount;
        $instructor = intdiv($basis * 70 + 50, 100);
        $delta = ($instructor * 100) - ($basis * 70);
        $allocation = $this->record(RevenueAllocation::class, ['payment_id' => $payment->id, 'instructor_id' => $course->instructor_id, 'policy_id' => $policy->id, 'basis_amount' => $basis, 'gateway_fee_amount' => null, 'instructor_rate' => '0.700000', 'instructor_amount' => $instructor, 'platform_amount' => $basis - $instructor, 'rounding_delta' => ($delta < 0 ? '-' : '').intdiv(abs($delta), 100).'.'.str_pad((string) (abs($delta) % 100), 2, '0', STR_PAD_LEFT).'0000', 'recognized_at' => $paid, 'eligible_at' => $paid->addDays(7), 'created_at' => $paid]);
        $this->audit('revenue.recognized', ['allocation_id' => $allocation->id, 'payment_id' => $payment->id], $paid);

        return $allocation;
    }

    private function grant(
        User $student,
        Course $course,
        ?Payment $payment,
        CarbonImmutable $time,
        ?int $rating = null,
        ?string $comment = null,
        ?string $reportStatus = null,
        int $progressCount = 2,
        ?string $reviewStatus = null,
    ): EnrollmentGrant {
        $enrollment = $this->record(Enrollment::class, ['user_id' => $student->id, 'course_id' => $course->id, 'enrolled_at' => $time, 'started_at' => $time->addHour(), 'created_at' => $time]);
        $grant = $this->record(EnrollmentGrant::class, ['enrollment_id' => $enrollment->id, 'payment_id' => $payment?->id, 'source' => $payment ? 'paid' : 'free', 'source_key' => 'demo-grant-'.$enrollment->id, 'granted_at' => $time, 'granted_revision_id' => $course->published_revision_id, 'created_at' => $time]);
        $this->audit('grant.created', ['grant_id' => $grant->id, 'enrollment_id' => $enrollment->id], $time);
        foreach ($course->lessons()->orderBy('section_id')->orderBy('order_index')->limit($progressCount)->get() as $index => $lesson) {
            $completed = $time->addHours($index + 2);
            $this->record(LessonProgress::class, ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => $completed, 'completion_method' => 'manual', 'last_accessed_at' => $completed, 'last_revision_id' => $course->published_revision_id, 'completed_revision_id' => $course->published_revision_id, 'created_at' => $time->addHour()]);
        }
        $review = $this->record(Review::class, [
            'enrollment_id' => $enrollment->id,
            'rating' => $rating ?? ($payment === null ? 4 : 5),
            'comment' => $comment ?? ($payment === null ? 'Bài nhập môn rõ ràng; tôi mong có thêm bài tập nâng cao.' : 'Nội dung dễ theo dõi, bài tập giúp tôi hiểu và tự thực hành được.'),
            'status' => $reviewStatus ?? 'published',
            'created_at' => $time->addDay(),
        ]);
        $reportStatus ??= $payment === null ? 'pending' : null;
        if ($reportStatus !== null) {
            $reportedAt = $time->addDay()->addHour();
            $reportAttributes = [
                'review_id' => $review->id,
                'user_id' => $this->admin->id,
                'reason' => 'Báo cáo demo để minh họa quy trình kiểm duyệt đánh giá.',
                'status' => $reportStatus,
                'created_at' => $reportedAt,
            ];
            if ($reportStatus !== 'pending') {
                $reportAttributes['resolved_by'] = $this->admin->id;
                $reportAttributes['resolved_at'] = $reportedAt->addHours(2);
                $reportAttributes['resolution'] = $reportStatus === 'resolved'
                    ? 'Đã kiểm tra nội dung và ghi nhận vi phạm quy định đánh giá.'
                    : 'Đã kiểm tra nội dung; báo cáo không có căn cứ để xử lý.';
            }
            $report = $this->record(ReviewReport::class, $reportAttributes);
            $context = ['report_id' => $report->id, 'review_id' => $review->id];
            $this->audit('review.reported', $context, $reportedAt);
            if ($reportStatus !== 'pending') {
                $this->audit('review.report.'.$reportStatus, $context, $reportedAt->addHours(2));
            }
        }

        return $grant;
    }

    private function unsettled(User $student, Course $course, string $scenario, CarbonImmutable $time): void
    {
        $order = Order::factory()->forCourse($course, $student)->create(['created_at' => $time]);
        $payment = Payment::factory()->forOrder($order)->create(['created_at' => $time]);
        $eventTime = $time;
        if ($scenario !== 'pending') {
            $order->status = 'expired';
            $eventTime = $order->expires_at;
            $order->expired_at = $eventTime;
            $order->saveOrFail();
        }
        if ($scenario === 'failed') {
            $payment->status = 'failed';
            $payment->result_code = '24';
            $payment->saveOrFail();
        } elseif ($scenario === 'late') {
            $eventTime = $order->expires_at->addMinutes(15);
            $payment->status = 'succeeded';
            $payment->provider_transaction_id = 'DEMO-LATE-'.$order->id;
            $payment->verified_at = $eventTime;
            $payment->succeeded_at = $eventTime;
            $payment->provider_paid_at = $eventTime;
            $payment->verification_source = 'ipn';
            $payment->reconciliation_status = 'required';
            $payment->saveOrFail();
            $this->notification($payment, $eventTime, false);
        }
        $this->audit('payment.'.$scenario, ['order_id' => $order->id, 'payment_id' => $payment->id], $eventTime);
    }

    private function notification(Payment $payment, CarbonImmutable $time, bool $applied): void
    {
        $payload = ['demo' => true, 'vnp_TxnRef' => $payment->provider_order_id, 'vnp_Amount' => (int) $payment->amount * 100];
        $bytes = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->record(PaymentNotification::class, ['payment_id' => $payment->id, 'provider' => $payment->provider, 'environment' => $payment->environment, 'merchant_account' => $payment->merchant_account, 'delivery_key' => hash('sha256', 'demo-'.$payment->id), 'source' => 'ipn', 'payload' => $payload, 'payload_hash' => hash('sha256', $bytes), 'verification_status' => 'valid', 'processing_status' => $applied ? 'applied' : 'pending', 'received_at' => $time, 'processed_at' => $applied ? $time : null, 'created_at' => $time]);
    }

    private function payout(RevenueAllocation $allocation, int $sequence): void
    {
        $time = $allocation->eligible_at->addDay();
        $proof = $this->file("DEMO ONLY — Không phải chứng từ ngân hàng.\nChi trả minh họa cho giảng viên Learnova.\n");
        $adjustment = $this->record(FinancialAdjustment::class, ['allocation_id' => $allocation->id, 'idempotency_key' => 'demo-fee-'.$allocation->id, 'kind' => 'gateway_fee_confirmation', 'instructor_delta' => 0, 'platform_delta' => 0, 'basis_delta' => 0, 'gateway_fee_delta' => 0, 'reason' => 'Demo: phí đã được xác nhận bằng 0, khác với phí chưa biết.', 'approved_by' => $this->admin->id, 'approved_at' => $time, 'effective_at' => $time, 'evidence_key' => $proof['key'], 'evidence_hash' => $proof['hash'], 'created_at' => $time]);
        $this->audit('fee.confirmed', ['adjustment_id' => $adjustment->id, 'allocation_id' => $allocation->id], $time);
        $amount = intdiv((int) $allocation->instructor_amount, 2);
        $payoutNumber = sprintf('DEMO-PAYOUT-%03d', $sequence);
        $transferReference = sprintf('DEMO-TRANSFER-%03d', $sequence);
        $payout = $this->record(Payout::class, ['instructor_id' => $allocation->instructor_id, 'environment' => 'sandbox', 'payout_number' => $payoutNumber, 'idempotency_key' => 'demo-payout-'.$sequence, 'amount' => $amount, 'channel_account' => 'demo-bank-source', 'external_reference' => $transferReference, 'destination_snapshot' => ['demo' => true, 'bank_name' => 'Ngân hàng minh họa', 'account_number' => 'DEMO-NOT-A-REAL-ACCOUNT', 'account_holder' => $allocation->instructor->name], 'status' => 'succeeded', 'created_by' => $this->admin->id, 'approved_at' => $time->addMinutes(5), 'confirmed_by' => $this->admin->id, 'confirmed_at' => $time->addMinutes(15), 'paid_at' => $time->addMinutes(10), 'evidence_key' => $proof['key'], 'evidence_hash' => $proof['hash'], 'created_at' => $time]);
        $this->record(PayoutItem::class, ['payout_id' => $payout->id, 'allocation_id' => $allocation->id, 'amount' => $amount, 'created_at' => $time]);
        $context = ['payout_id' => $payout->id, 'allocation_id' => $allocation->id];
        $this->audit('payout.created', $context, $time);
        $this->audit('payout.approved', $context, $time->addMinutes(5));
        $this->audit('payout.confirmed', $context, $time->addMinutes(15));
    }

    /** @param array<string, int> $context */
    private function audit(string $action, array $context, CarbonImmutable $time, ?User $actor = null): void
    {
        $this->record(AuditLog::class, $context + ['actor_id' => ($actor ?? $this->admin)->id, 'action' => $action, 'idempotency_key' => 'demo:'.$action.':'.hash('sha256', json_encode($context, JSON_THROW_ON_ERROR)), 'occurred_at' => $time, 'created_at' => $time]);
    }

    /** @return array{key: string, hash: string} */
    private function file(string $bytes): array
    {
        $hash = hash('sha256', $bytes);
        $key = 'demo/learnova-v2/'.$hash.'.txt';
        if (! Storage::disk('local')->exists($key)) {
            if (! Storage::disk('local')->put($key, $bytes)) {
                throw new RuntimeException('Could not write the private demo document.');
            }
            $this->newFiles[] = $key;
        } elseif (hash('sha256', Storage::disk('local')->get($key)) !== $hash) {
            throw new RuntimeException('Existing demo object differs from its immutable hash.');
        }

        return ['key' => $key, 'hash' => $hash];
    }

    /** @template T of Model @param class-string<T> $class @param array<string, mixed> $attributes @return T */
    private function record(string $class, array $attributes): Model
    {
        return Model::unguarded(fn (): Model => $class::create($attributes));
    }
}
