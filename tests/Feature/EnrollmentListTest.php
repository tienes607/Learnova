<?php

use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\EnrollmentStats;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Widgets\EnrollmentCoursesTableWidget;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('guests must sign in to view all enrollments', function (): void {
    $this->get(EnrollmentStats::getUrl(panel: 'admin'))->assertRedirectToRoute('filament.admin.auth.login');
});

test('only admins can read the enrollment list', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get(EnrollmentStats::getUrl(panel: 'admin'))->assertForbidden();
})->with(['student', 'instructor']);

test('admins can find historical enrollments including revoked grants and missing grants', function (): void {
    $admin = User::factory()->admin()->create();
    $grant = modelFixture('EnrollmentGrant')['root'];
    $revoked = $grant->enrollment;
    $grant->forceFill(['revoked_by' => $admin->id, 'revoked_at' => now(), 'revocation_reason' => 'Cấp quyền nhầm'])->save();
    $email = $revoked->learner->email;
    $revoked->learner->delete();
    $revoked->course->delete();
    $missing = modelFixture('Enrollment')['root'];
    $active = modelFixture('EnrollmentGrant')['root']->enrollment;

    $this->actingAs($admin)->get(EnrollmentManagement::getUrl())->assertSee(EnrollmentStats::getUrl());
    $this->get(EnrollmentStats::getUrl())->assertSee('Tất cả ghi danh')->assertSee($email);
    Livewire::test(EnrollmentStats::class)
        ->assertCanSeeTableRecords([$revoked, $missing, $active])
        ->searchTable($email)->assertCanSeeTableRecords([$revoked])->assertCanNotSeeTableRecords([$missing, $active])
        ->mountAction(TestAction::make('view')->table($revoked))
        ->assertMountedActionModalSee(['Đã thu hồi', 'Cấp quyền nhầm', $admin->name, 'Miễn phí', 'Chưa có bài học'])
        ->call('unmountAction')->searchTable('')
        ->filterTable('access', 'missing')->assertCanSeeTableRecords([$missing])->assertCanNotSeeTableRecords([$revoked, $active])
        ->filterTable('access', 'active')->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$revoked, $missing])
        ->filterTable('access', 'revoked')->assertCanSeeTableRecords([$revoked])->assertCanNotSeeTableRecords([$active, $missing]);
});

test('paid enrollment details show the linked order and verified payment status', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $payment = $models['Payment'];
    $payment->forceFill(['verification_source' => 'ipn'])->save();
    $order = $models['Order'];
    $paid = $models['User']->enrollments()->forceCreate(['course_id' => $order->course_id, 'enrolled_at' => now()]);
    $paid->grant()->forceCreate([
        'source' => 'paid', 'source_key' => 'payment-'.$payment->id, 'payment_id' => $payment->id,
        'granted_at' => now(), 'granted_revision_id' => $order->purchased_revision_id,
    ]);
    $free = modelFixture('EnrollmentGrant')['root']->enrollment;

    Livewire::actingAs($models['Admin'])->test(EnrollmentStats::class)
        ->filterTable('source', 'paid')->assertCanSeeTableRecords([$paid])->assertCanNotSeeTableRecords([$free])
        ->mountAction(TestAction::make('view')->table($paid))
        ->assertMountedActionModalSee(['Trả phí', $order->order_number, $payment->provider_transaction_id, 'Thành công'])
        ->assertMountedActionModalSeeHtml(OrderResource::getUrl('view', ['record' => $order]));
});

test('admin progress uses the current curriculum and retains completion for unchanged lessons', function (): void {
    $this->travelTo('2026-12-14 10:00:00');
    $course = Course::factory()->create();
    $section = Section::factory()->for($course)->create();
    $first = Lesson::factory()->for($section)->create();
    $second = Lesson::factory()->for($section)->create(['order_index' => 2]);
    $revision = CourseRevision::factory()->for($course)->create(['content_snapshot' => [
        'sections' => [['title' => 'Cơ bản', 'lessons' => [
            ['lesson_id' => (string) $first->id, 'title' => 'Làm quen với PHP'],
            ['lesson_id' => (string) $second->id, 'title' => 'Thực hành PHP'],
        ]]],
    ]]);
    $third = Lesson::factory()->for($section)->create(['order_index' => 3]);
    $otherRevision = CourseRevision::factory()->for($course)->create(['content_snapshot' => [
        'sections' => [['title' => 'Cơ bản', 'lessons' => [
            ['lesson_id' => $first->id, 'title' => 'Làm quen với PHP'],
            ['lesson_id' => $second->id, 'title' => 'Thực hành PHP'],
            ['lesson_id' => $third->id, 'title' => 'Bài mới bổ sung'],
        ]]],
    ]]);
    $course->forceFill(['status' => 'published', 'published_revision_id' => $otherRevision->id])->save();
    $enrollments = User::factory()->count(2)->create()->map(function (User $student) use ($course, $revision): Enrollment {
        $enrollment = $student->enrollments()->forceCreate(['course_id' => $course->id, 'enrolled_at' => now()]);
        $enrollment->grant()->forceCreate(['source' => 'free', 'source_key' => 'free-'.$enrollment->id,
            'granted_at' => now(), 'granted_revision_id' => $revision->id]);

        return $enrollment;
    });
    [$started, $new] = $enrollments;
    foreach ([[$first, $revision], [$second, $otherRevision]] as [$lesson, $version]) {
        $started->progress()->forceCreate([
            'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now(),
            'completion_method' => 'manual', 'completed_revision_id' => $version->id,
        ]);
    }
    $other = modelFixture('Enrollment')['root'];

    $filters = ['filters' => ['course' => ['value' => $course->id]]];
    $this->actingAs(User::factory()->admin()->create());
    Livewire::withoutLazyLoading()->test(EnrollmentCoursesTableWidget::class)
        ->assertCanSeeTableRecords([$course])
        ->assertSee(EnrollmentStats::getUrl($filters));
    Livewire::withQueryParams($filters)->test(EnrollmentStats::class)
        ->assertCanSeeTableRecords([$started, $new])->assertCanNotSeeTableRecords([$other])
        ->assertTableColumnStateSet('completion', '2/3 bài · 67%', $started)
        ->assertTableColumnStateSet('completion', '0/3 bài · 0%', $new)
        ->mountAction(TestAction::make('view')->table($started))
        ->assertMountedActionModalSee(['Làm quen với PHP', 'Đã hoàn thành', 'Thực hành PHP', 'Bài mới bổ sung', 'Chưa hoàn thành']);
});

test('a learner profile links to just their own enrollment history and progress', function (): void {
    $grant = modelFixture('EnrollmentGrant')['root'];
    $other = modelFixture('Enrollment')['root'];
    $filters = ['filters' => ['learner' => ['value' => $grant->enrollment->user_id]]];
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ViewUser::class, ['record' => $grant->enrollment->user_id])
        ->assertSee('Khóa học đã ghi danh')->assertSee('Miễn phí')
        ->assertSee(EnrollmentStats::getUrl($filters));
    Livewire::withQueryParams($filters)->test(EnrollmentStats::class)
        ->assertCanSeeTableRecords([$grant->enrollment])->assertCanNotSeeTableRecords([$other]);
});
