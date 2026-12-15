<?php

use App\Filament\Pages\SystemAuditLog;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Instructors\Pages\ListInstructors;
use App\Filament\Resources\ReviewReports\Pages\ListReviewReports;
use App\Filament\Resources\ReviewReports\Pages\ViewReviewReport;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Livewire\Student\Catalog;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseApprovedNotification;
use App\Notifications\CourseRejectedNotification;
use App\Services\CourseGovernance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->freezeSecond();
});

test('promoting a student moves the same account to instructor management and preserves its audit trail', function (): void {
    $admin = User::factory()->admin()->create();
    $email = 'promotion@learnova.test';
    Livewire::actingAs($admin)->test(CreateUser::class)
        ->fillForm([
            'name' => 'Nguyễn Minh Anh', 'email' => $email, 'password' => 'SecretPass123!',
            'role' => 'student', 'status' => 'active',
        ])->call('create')->assertHasNoFormErrors();
    $student = User::where('email', $email)->sole();

    Livewire::test(ListUsers::class)->searchTable($email)
        ->callTableAction('changeRole', $student, data: ['role' => 'instructor'])
        ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$student]);

    Livewire::test(ListInstructors::class)->searchTable($email)
        ->assertCanSeeTableRecords([$student])
        ->callTableAction('lock', $student, data: ['reason' => 'Kiểm tra hồ sơ'])
        ->assertHasNoTableActionErrors();
    $this->assertDatabaseHas('users', ['id' => $student->id, 'role' => 'instructor', 'status' => 'locked']);
    Livewire::test(ListInstructors::class)->callTableAction('unlock', $student->refresh())->assertHasNoTableActionErrors();
    $this->assertDatabaseHas('users', ['id' => $student->id, 'role' => 'instructor', 'status' => 'active']);
    $events = $student->subjectAuditLogs()->where('actor_id', $admin->id)->orderByDesc('id')->get();
    expect($events->pluck('action')->all())->toBe([
        'instructor.unlocked', 'instructor.locked', 'user.role_changed', 'user.role_assigned',
    ]);
    Livewire::test(SystemAuditLog::class)->searchTable($admin->email)->assertCanSeeTableRecords($events, inOrder: true);
});

test('only the corrected submission can go on sale and republishing restores the approved course in its category', function (): void {
    $admin = User::factory()->admin()->create();
    Livewire::actingAs($admin)->test(CreateCategory::class)
        ->fillForm(['name' => 'Kiểm thử ứng dụng', 'slug' => 'kiem-thu-ung-dung'])
        ->call('create')->assertHasNoFormErrors();
    $category = Category::where('slug', 'kiem-thu-ung-dung')->sole();
    $course = Course::factory()->for($category)->create(['title' => 'Bản cần sửa']);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $governance = app(CourseGovernance::class);
    $original = $governance->submit($course->instructor, $course->refresh(), $course->content_version);
    Notification::fake();
    Livewire::test(ListCourses::class)->set('activeTab', 'pending')
        ->callTableAction('reject', $course, data: ['reason' => 'Cần mô tả rõ nội dung.'])
        ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$course]);
    Notification::assertSentTo($course->instructor, CourseRejectedNotification::class);
    $this->assertDatabaseHas('course_submissions', ['id' => $original->id, 'status' => 'rejected']);
    $course->update(['title' => 'Kiểm thử Laravel với Pest']);
    $replacement = $governance->submit($course->instructor, $course->refresh(), $course->content_version);
    Livewire::test(Catalog::class)->set('categories', [$category->id])->assertDontSeeText($course->title);

    Livewire::test(ListCourses::class)->filterTable('category_id', $category->id)
        ->callTableAction('approve', $course)->assertHasNoTableActionErrors();

    Notification::assertSentTo($course->instructor, CourseApprovedNotification::class);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'published_revision_id' => $replacement->revision_id]);
    Livewire::test(Catalog::class)->set('categories', [$category->id])
        ->assertSeeText($course->title)->assertDontSeeText('Bản cần sửa');
    Livewire::test(ListCourses::class)->callTableAction('unpublish', $course->refresh(), data: ['reason' => 'Rà soát'])
        ->assertHasNoTableActionErrors();
    Livewire::test(Catalog::class)->set('categories', [$category->id])->assertDontSeeText($course->title);
    Livewire::test(EditCategory::class, ['record' => $category->id])->callAction('delete')
        ->assertNotified('Không thể xóa danh mục còn khóa học hoặc dữ liệu lịch sử.');
    $course->update(['title' => 'Bản nháp chưa gửi duyệt']);
    Livewire::test(ListCourses::class)->callTableAction('publish', $course->refresh())->assertHasNoTableActionErrors();
    Livewire::test(Catalog::class)->set('categories', [$category->id])
        ->assertSeeText('Kiểm thử Laravel với Pest')->assertDontSeeText('Bản nháp chưa gửi duyệt');
    $this->assertDatabaseHas('courses', [
        'id' => $course->id, 'category_id' => $category->id, 'published_revision_id' => $replacement->revision_id, 'status' => 'published',
    ]);
});

test('removing a review clears pending alerts but preserves the decision of an earlier moderator', function (): void {
    $previousAdmin = User::factory()->admin()->create();
    $admin = User::factory()->admin()->create();
    $models = modelFixture('ReviewReport')['models'];
    $review = $models['Review'];
    $previous = $models['ReviewReport'];
    Livewire::actingAs($previousAdmin)->test(ViewReviewReport::class, ['record' => $previous->id])
        ->callAction('dismiss')->assertHasNoActionErrors();
    $reporter = User::factory()->create();
    $reason = 'Nội dung không liên quan đến bài học';
    $this->actingAs($reporter)->post(route('reviews.reports.store', $review), ['reason' => $reason])
        ->assertSessionHasNoErrors();
    $report = $review->reports()->where('user_id', $reporter->id)->sole();
    $url = route('filament.admin.resources.review-reports.view', $report);
    Livewire::actingAs($admin)->test('admin-alert-list')->assertSee($url, false)->assertSeeText($reason);

    Livewire::test(ViewReviewReport::class, ['record' => $report->id])
        ->callAction('resolve_remove', data: ['resolution' => 'Đã xác minh vi phạm.'])
        ->assertHasNoActionErrors()->assertNotified('Xử lý báo cáo thành công.');

    Livewire::test('admin-alert-list')->assertDontSee($url, false);
    Livewire::test(ListReviewReports::class)->set('activeTab', 'dismissed')->assertCanSeeTableRecords([$previous])
        ->set('activeTab', 'resolved')->assertCanSeeTableRecords([$report])->assertCanNotSeeTableRecords([$previous]);
    Livewire::test(ListReviews::class)->set('activeTab', 'deleted')->assertCanSeeTableRecords([$review]);
    $this->assertDatabaseHas('review_reports', [
        'id' => $previous->id, 'status' => 'dismissed', 'resolved_by' => $previousAdmin->id, 'resolution' => 'Bỏ qua báo cáo.',
    ]);
    $this->assertDatabaseHas('review_reports', ['id' => $report->id, 'status' => 'resolved', 'resolved_by' => $admin->id]);
    $this->get($url)->assertSeeText($reason)->assertSeeText($review->comment)->assertSeeText('Đã xác minh vi phạm.');
});
