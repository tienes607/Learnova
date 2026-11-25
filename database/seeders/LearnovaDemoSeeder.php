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
use RuntimeException;
use Throwable;

class LearnovaDemoSeeder extends Seeder
{
    private const MARKER = 'learnova-demo-v1:complete';

    private CarbonImmutable $now;

    private User $admin;

    /** @var list<string> */
    private array $newFiles = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Learnova demo data is restricted to local/testing environments.');
        }

        $this->now = CarbonImmutable::now()->startOfSecond();
        $this->newFiles = [];

        try {
            DB::transaction(function (): void {
                if (AuditLog::where('idempotency_key', self::MARKER)->exists()) {
                    $this->command?->info('Learnova demo v1 already exists; no records changed.');

                    return;
                }

                if (RevenuePolicy::exists()) {
                    throw new RuntimeException('Demo seeding requires no existing revenue policy; it will not introduce overlapping policies.');
                }

                $emails = ['admin@learnova.test', 'minh@learnova.test', 'linh@learnova.test'];
                foreach (range(1, 8) as $number) {
                    $emails[] = 'student'.$number.'@learnova.test';
                }
                if (User::withTrashed()->whereIn('email', $emails)->exists()) {
                    throw new RuntimeException('Reserved demo accounts already exist without the completion marker; no data was overwritten.');
                }

                $created = $this->now->subDays(60);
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
                    'effective_from' => $this->now->subDays(50), 'instructor_rate' => '0.700000',
                    'basis_rule' => 'net_paid_before_gateway_fee', 'fee_bearer' => 'platform',
                    'fee_rule' => 'platform_absorbs_gateway_fee', 'rounding_rule' => 'half_up_instructor_remainder_platform',
                    'waiting_period_days' => 7, 'eligibility_basis' => 'payment_verified_at',
                    'approved_by' => $this->admin->id, 'approved_at' => $this->now->subDays(50), 'created_at' => $this->now->subDays(50),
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

                $this->unsettled($students[5], $laravel, 'failed');
                $this->unsettled($students[6], $figma, 'late');
                $this->unsettled($students[7], $laravel, 'pending');
                $this->payout($older);
                $this->record(AuditLog::class, ['actor_id' => $this->admin->id, 'subject_user_id' => $this->admin->id, 'action' => 'demo.seeded', 'idempotency_key' => self::MARKER, 'occurred_at' => $this->now]);
            });
        } catch (Throwable $exception) {
            foreach ($this->newFiles as $key) {
                Storage::disk('local')->delete($key);
            }
            throw $exception;
        }
    }

    /** @param list<string> $sectionTitles */
    private function course(User $instructor, Category $category, string $title, string $slug, int $price, ?int $sale, array $sectionTitles, bool $publish): Course
    {
        $created = $this->now->subDays(45);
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
        if ($publish) {
            $submitted = $this->now->subDays(40);
            $approved = $submitted->addDay();
            $revision = CourseRevision::factory()->for($course)->create(['content_snapshot' => $this->snapshot($course), 'created_at' => $submitted]);
            $submission = $this->record(CourseSubmission::class, ['course_id' => $course->id, 'revision_id' => $revision->id, 'submitted_by' => $instructor->id, 'status' => 'approved', 'submitted_at' => $submitted, 'reviewed_by' => $this->admin->id, 'reviewed_at' => $approved, 'created_at' => $submitted]);
            $course->published_revision_id = $revision->id;
            $course->status = 'published';
            $course->published_at = $approved;
            $course->saveOrFail();
            $context = ['course_id' => $course->id, 'revision_id' => $revision->id, 'submission_id' => $submission->id];
            $this->audit('course.submitted', $context, $submitted, $instructor);
            $this->audit('course.approved', $context, $approved);
            $this->audit('course.published', $context, $approved);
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

    private function purchase(User $student, Course $course, RevenuePolicy $policy, CarbonImmutable $time): RevenueAllocation
    {
        $order = Order::factory()->forCourse($course, $student)->create(['created_at' => $time]);
        $paid = $time->addMinutes(5);
        $payment = Payment::factory()->forOrder($order)->create(['status' => 'succeeded', 'provider_transaction_id' => 'DEMO-TXN-'.$order->id, 'verified_at' => $paid, 'succeeded_at' => $paid, 'provider_paid_at' => $paid, 'verification_source' => 'ipn', 'created_at' => $time]);
        $order->status = 'paid';
        $order->settled_payment_id = $payment->id;
        $order->paid_at = $paid;
        $order->saveOrFail();
        $this->notification($payment, $paid, true);
        $this->audit('order.settled', ['order_id' => $order->id, 'payment_id' => $payment->id], $paid);
        $this->grant($student, $course, $payment, $paid);
        $basis = (int) $order->amount;
        $instructor = intdiv($basis * 70 + 50, 100);
        $delta = ($instructor * 100) - ($basis * 70);
        $allocation = $this->record(RevenueAllocation::class, ['payment_id' => $payment->id, 'instructor_id' => $course->instructor_id, 'policy_id' => $policy->id, 'basis_amount' => $basis, 'gateway_fee_amount' => null, 'instructor_rate' => '0.700000', 'instructor_amount' => $instructor, 'platform_amount' => $basis - $instructor, 'rounding_delta' => ($delta < 0 ? '-' : '').intdiv(abs($delta), 100).'.'.str_pad((string) (abs($delta) % 100), 2, '0', STR_PAD_LEFT).'0000', 'recognized_at' => $paid, 'eligible_at' => $paid->addDays(7), 'created_at' => $paid]);
        $this->audit('revenue.recognized', ['allocation_id' => $allocation->id, 'payment_id' => $payment->id], $paid);

        return $allocation;
    }

    private function grant(User $student, Course $course, ?Payment $payment, CarbonImmutable $time): EnrollmentGrant
    {
        $enrollment = $this->record(Enrollment::class, ['user_id' => $student->id, 'course_id' => $course->id, 'enrolled_at' => $time, 'started_at' => $time->addHour(), 'created_at' => $time]);
        $grant = $this->record(EnrollmentGrant::class, ['enrollment_id' => $enrollment->id, 'payment_id' => $payment?->id, 'source' => $payment ? 'paid' : 'free', 'source_key' => 'demo-grant-'.$enrollment->id, 'granted_at' => $time, 'granted_revision_id' => $course->published_revision_id, 'created_at' => $time]);
        $this->audit('grant.created', ['grant_id' => $grant->id, 'enrollment_id' => $enrollment->id], $time);
        foreach ($course->lessons()->orderBy('section_id')->orderBy('order_index')->limit(2)->get() as $index => $lesson) {
            $completed = $time->addHours($index + 2);
            $this->record(LessonProgress::class, ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => $completed, 'completion_method' => 'manual', 'last_accessed_at' => $completed, 'last_revision_id' => $course->published_revision_id, 'completed_revision_id' => $course->published_revision_id, 'created_at' => $time->addHour()]);
        }
        $review = $this->record(Review::class, ['enrollment_id' => $enrollment->id, 'rating' => $payment === null ? 4 : 5, 'comment' => $payment === null ? 'Bài nhập môn rõ ràng; tôi mong có thêm bài tập nâng cao.' : 'Nội dung dễ theo dõi, bài tập giúp tôi hiểu và tự thực hành được.', 'created_at' => $time->addDay()]);
        if ($payment === null) {
            $this->record(ReviewReport::class, ['review_id' => $review->id, 'user_id' => $this->admin->id, 'reason' => 'Báo cáo minh họa cần kiểm tra nội dung đánh giá.', 'created_at' => $time->addDay()->addHour()]);
        }

        return $grant;
    }

    private function unsettled(User $student, Course $course, string $scenario): void
    {
        $time = $scenario === 'pending' ? $this->now : $this->now->subDay();
        $order = Order::factory()->forCourse($course, $student)->create(['created_at' => $time]);
        $payment = Payment::factory()->forOrder($order)->create(['created_at' => $time]);
        if ($scenario !== 'pending') {
            $order->status = 'expired';
            $order->expired_at = $time->addMinutes(30);
            $order->saveOrFail();
        }
        if ($scenario === 'failed') {
            $payment->status = 'failed';
            $payment->result_code = '1006';
            $payment->saveOrFail();
        } elseif ($scenario === 'late') {
            $payment->status = 'succeeded';
            $payment->provider_transaction_id = 'DEMO-LATE-'.$order->id;
            $payment->verified_at = $time->addHour();
            $payment->succeeded_at = $time->addHour();
            $payment->provider_paid_at = $time->addHour();
            $payment->verification_source = 'ipn';
            $payment->reconciliation_status = 'required';
            $payment->saveOrFail();
            $this->notification($payment, $time->addHour(), false);
        }
        $this->audit('payment.'.$scenario, ['order_id' => $order->id, 'payment_id' => $payment->id], $scenario === 'pending' ? $time : $time->addHour());
    }

    private function notification(Payment $payment, CarbonImmutable $time, bool $applied): void
    {
        $payload = ['demo' => true, 'request_id' => $payment->request_id, 'amount' => $payment->amount];
        $bytes = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->record(PaymentNotification::class, ['payment_id' => $payment->id, 'provider' => 'momo', 'environment' => 'sandbox', 'merchant_account' => 'learnova-demo', 'delivery_key' => hash('sha256', 'demo-'.$payment->id), 'source' => 'ipn', 'payload' => $payload, 'payload_hash' => hash('sha256', $bytes), 'verification_status' => 'valid', 'processing_status' => $applied ? 'applied' : 'pending', 'received_at' => $time, 'processed_at' => $applied ? $time : null, 'created_at' => $time]);
    }

    private function payout(RevenueAllocation $allocation): void
    {
        $time = $this->now->subDays(2);
        $proof = $this->file("DEMO ONLY — Không phải chứng từ ngân hàng.\nChi trả minh họa cho giảng viên Learnova.\n");
        $adjustment = $this->record(FinancialAdjustment::class, ['allocation_id' => $allocation->id, 'idempotency_key' => 'demo-fee-'.$allocation->id, 'kind' => 'gateway_fee_confirmation', 'instructor_delta' => 0, 'platform_delta' => 0, 'basis_delta' => 0, 'gateway_fee_delta' => 0, 'reason' => 'Demo: phí đã được xác nhận bằng 0, khác với phí chưa biết.', 'approved_by' => $this->admin->id, 'approved_at' => $time, 'effective_at' => $time, 'evidence_key' => $proof['key'], 'evidence_hash' => $proof['hash'], 'created_at' => $time]);
        $this->audit('fee.confirmed', ['adjustment_id' => $adjustment->id, 'allocation_id' => $allocation->id], $time);
        $amount = intdiv((int) $allocation->instructor_amount, 2);
        $payout = $this->record(Payout::class, ['instructor_id' => $allocation->instructor_id, 'environment' => 'sandbox', 'payout_number' => 'DEMO-PAYOUT-001', 'idempotency_key' => 'demo-payout-001', 'amount' => $amount, 'channel_account' => 'demo-bank-source', 'external_reference' => 'DEMO-TRANSFER-001', 'destination_snapshot' => ['demo' => true, 'bank_name' => 'Ngân hàng minh họa', 'account_number' => 'DEMO-NOT-A-REAL-ACCOUNT', 'account_holder' => $allocation->instructor->name], 'status' => 'succeeded', 'created_by' => $this->admin->id, 'approved_at' => $time->addMinutes(5), 'confirmed_by' => $this->admin->id, 'confirmed_at' => $time->addMinutes(15), 'paid_at' => $time->addMinutes(10), 'evidence_key' => $proof['key'], 'evidence_hash' => $proof['hash'], 'created_at' => $time]);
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
        $key = 'demo/learnova-v1/'.$hash.'.txt';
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
