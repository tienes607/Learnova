<?php

use App\Models\AuditLog;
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
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\Review;
use App\Models\Section;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\CourseRevisionFactory;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LearnovaDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-31 23:59:59'));
    Storage::fake('local');
});

test('demo seeding creates coherent catalog snapshots and private documents without duplicates', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::where('email', 'like', '%@learnova.test')->count())->toBeGreaterThan(200);
    $instructors = User::where('role', 'instructor')->get();
    expect($instructors)->toHaveCount(7);
    foreach ($instructors as $instructor) {
        expect($instructor->payout_account)->toMatchArray(['account_holder' => $instructor->name, 'bank_name' => 'Ngân hàng minh họa'])
            ->and($instructor->payout_account['registration_id'])->toBeUuid()
            ->and($instructor->payout_account['account_number'])->toMatch('/^\d+$/');
    }
    expect($instructors->pluck('payout_account.account_number')->unique())->toHaveCount(7);
    expect(Course::count())->toBeGreaterThan(20);
    expect(Course::where('status', 'published')->count())->toBeGreaterThan(20);
    expect(Section::count())->toBeGreaterThan(40);
    expect(Lesson::count())->toBeGreaterThan(100);
    expect(LessonAsset::count())->toBeGreaterThan(40);
    expect(CourseRevision::count())->toBeGreaterThan(20);
    $monthlyPaidOrderCounts = Order::where('status', 'paid')->get()
        ->groupBy(fn (Order $order): string => $order->created_at->format('Y-m'))
        ->map->count();
    expect($monthlyPaidOrderCounts)->toHaveCount(12);
    expect($monthlyPaidOrderCounts->unique())->toHaveCount(12);
    $laravel = Course::where('slug', 'demo-laravel')->firstOrFail();
    expect($laravel->publishedRevision->version_no)->toBe(1);
    expect($laravel->title)->not->toBe($laravel->publishedRevision->title);
    expect(CourseSubmission::where('course_id', $laravel->id)->where('status', 'pending')->count())->toBe(1);
    foreach (CourseRevision::all() as $revision) {
        $attributes = $revision->getAttributes();
        $attributes['content_snapshot'] = $revision->content_snapshot;
        expect(CourseRevisionFactory::snapshotHash($attributes))->toBe($revision->snapshot_hash);
        foreach ($revision->content_snapshot['sections'] as $section) {
            expect(is_string($section['section_id']))->toBeTrue();
            foreach ($section['lessons'] as $lesson) {
                expect(Lesson::findOrFail($lesson['lesson_id'])->course_id)->toBe($revision->course_id);
                foreach ($lesson['assets'] as $asset) {
                    expect(hash('sha256', Storage::disk('local')->get($asset['object_key'])))->toBe($asset['sha256']);
                }
            }
        }
    }
    $missing = $instructors->first();
    $missing->forceFill(['payout_account' => null])->saveOrFail();
    $registered = $instructors->last();
    $savedAccount = [...$registered->payout_account, 'bank_name' => 'Ngân hàng đã đăng ký'];
    $registered->forceFill(['payout_account' => $savedAccount])->saveOrFail();
    $outsideDemo = User::factory()->instructor()->create();
    $counts = [User::count(), AuditLog::count(), CourseRevision::count(), Order::count()];
    $this->seed(DatabaseSeeder::class);
    expect([User::count(), AuditLog::count(), CourseRevision::count(), Order::count()])->toBe($counts);
    expect($missing->refresh()->payout_account['account_holder'])->toBe($missing->name);
    expect($registered->refresh()->payout_account)->toBe($savedAccount);
    expect($outsideDemo->refresh()->payout_account)->toBeNull();
    expect(Hash::check('LearnovaDemo!2026', User::where('email', 'admin@learnova.test')->firstOrFail()->password))->toBeTrue();
});

test('demo finances and access reflect settled failed late and free scenarios', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(Order::count())->toBeGreaterThan(100);
    expect(Payment::count())->toBe(Order::count());
    expect(RevenueAllocation::count())->toBeGreaterThan(100);
    expect(Enrollment::count())->toBeGreaterThan(100);
    expect(EnrollmentGrant::where('source', 'free')->count())->toBeGreaterThan(2);
    expect(EnrollmentGrant::where('source', 'paid')->count())->toBeGreaterThan(100);
    expect(LessonProgress::where('is_completed', true)->count())->toBeGreaterThan(10);
    foreach (Payment::where('status', 'failed')->orWhere('reconciliation_status', 'required')->orWhere('status', 'pending')->get() as $payment) {
        expect($payment->grant)->toBeNull();
        expect($payment->allocation)->toBeNull();
        expect($payment->settledOrder)->toBeNull();
    }
    $late = Payment::where('reconciliation_status', 'required')->firstOrFail();
    expect($late->order->status)->toBe('expired');
    expect($late->order->expires_at->diffInSeconds($late->order->created_at, true))->toEqual(3600);
    expect($late->order->expired_at->equalTo($late->order->expires_at))->toBeTrue();
    expect($late->verified_at->greaterThan($late->order->expires_at))->toBeTrue();
    foreach (EnrollmentGrant::where('source', 'paid')->get() as $grant) {
        expect($grant->payment->settledOrder->user_id)->toBe($grant->enrollment->user_id);
        expect($grant->payment->settledOrder->course_id)->toBe($grant->enrollment->course_id);
    }
    $revoked = EnrollmentGrant::whereNotNull('revoked_at')->sole();
    expect($revoked->enrollment->progress)->toHaveCount(2);
    expect($revoked->enrollment->review->status)->toBe('published');
    expect(RevenueAllocation::where('eligible_at', '>', now())->count())->toBeGreaterThan(0);
    foreach (RevenueAllocation::all() as $allocation) {
        expect((int) $allocation->instructor_amount + (int) $allocation->platform_amount)->toBe((int) $allocation->basis_amount);
        expect($allocation->eligible_at->equalTo($allocation->payment->verified_at->addDays(7)))->toBeTrue();
    }
    expect(Payout::count())->toBeGreaterThan(10);
    $payout = Payout::firstOrFail();
    $allocation = $payout->items->sole()->allocation;
    expect($payout->created_by)->toBe($payout->confirmed_by);
    expect($payout->destination_snapshot['demo'])->toBeTrue();
    expect($payout->getRawOriginal('destination_snapshot'))->not->toContain('DEMO-NOT-A-REAL-ACCOUNT');
    expect((int) $payout->amount)->toBe((int) $payout->items()->sum('amount'));
    expect((int) $payout->amount)->toBeLessThan((int) $allocation->instructor_amount);
    expect($allocation->eligible_at->lessThan($payout->created_at))->toBeTrue();
    expect($allocation->gateway_fee_amount)->toBeNull();
    expect(FinancialAdjustment::firstOrFail()->gateway_fee_delta)->toBe('0.00');
    expect(Review::count())->toBeGreaterThan(100);
});

test('demo seed refuses reserved accounts without overwriting existing data', function (): void {
    $admin = User::factory()->create(['email' => 'admin@learnova.test', 'name' => 'Existing owner']);

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(RuntimeException::class);
    expect($admin->fresh()->name)->toBe('Existing owner');
    expect(Course::count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('demo seed is blocked outside local and testing', function (): void {
    $previous = app()->environment();
    app()->instance('env', 'production');
    try {
        expect(fn () => (new LearnovaDemoSeeder)->run())->toThrow(RuntimeException::class);
        expect(User::count())->toBe(0);
    } finally {
        app()->instance('env', $previous);
    }
});

test('factories preserve shared course membership and respect explicit sibling positions', function (): void {
    $course = Course::factory()->free()->create();
    $sections = Section::factory()->for($course)->count(2)->sequence(['order_index' => 1], ['order_index' => 2])->create();
    $lessons = Lesson::factory()->for($sections->first())->count(2)->sequence(['order_index' => 1], ['order_index' => 2])->create();
    $revision = CourseRevision::factory()->for($course)->create();

    expect($sections->pluck('order_index')->all())->toBe([1, 2]);
    expect($lessons->pluck('order_index')->all())->toBe([1, 2]);
    expect($lessons->pluck('course_id')->unique()->all())->toBe([$course->id]);
    expect($revision->category_id)->toBe($course->category_id);
    expect($revision->created_by)->toBe($course->instructor_id);
    expect($course->effective_price)->toBe('0.00');
});

test('order and payment factories require an explicit eligible sales context', function (): void {
    $course = Course::factory()->free()->create();
    $buyer = User::factory()->create();
    expect(fn () => Order::factory()->forCourse($course, $buyer))->toThrow(InvalidArgumentException::class);
    expect(fn () => Order::factory()->make())->toThrow(LogicException::class);
    expect(fn () => Payment::factory()->make())->toThrow(LogicException::class);
});
