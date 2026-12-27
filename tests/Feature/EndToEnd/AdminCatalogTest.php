<?php

use App\Filament\Pages\CourseStats;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Filament\Resources\Instructors\Pages\ListInstructors;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Livewire\Instructor\Curriculum;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseApprovedNotification;
use App\Notifications\CourseRejectedNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/Checkout.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['course-basic.enabled' => true]);
});

test('a rejected submission can be corrected, approved, sold and taken off sale without losing the purchase', function (): void {
    configureTestCheckout();
    $admin = User::factory()->admin()->create();
    publishCheckoutPolicy($admin);
    $course = Course::factory()->create(['title' => 'Chuyên đề cơ sở dữ liệu']);
    $instructor = $course->instructor;
    Lesson::factory()->for(Section::factory()->for($course))->create();
    Notification::fake();

    Livewire::actingAs($instructor)->test(Curriculum::class, ['course' => $course])
        ->call('submitForReview')->assertRedirectToRoute('instructor.courses.index');
    $first = $course->submissions()->sole();
    Livewire::actingAs($admin)->test(ListCourses::class)->set('activeTab', 'pending')
        ->searchTable('CƠ SỞ DỮ LIỆU')->filterTable('category_id', $course->category_id)
        ->assertCanSeeTableRecords([$course])->callTableAction('reject', $course, data: ['reason' => 'Bổ sung bài tập'])
        ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$course]);
    Notification::assertSentTo($instructor, CourseRejectedNotification::class);
    $this->assertDatabaseHas('course_submissions', ['id' => $first->id, 'status' => 'rejected']);
    $this->get(route('catalog.index'))->assertDontSee($course->title);

    Lesson::factory()->for($course->sections()->sole())->create(['title' => 'Bài tập truy vấn', 'order_index' => 2]);
    Livewire::actingAs($instructor)->test(Curriculum::class, ['course' => $course->refresh()])
        ->call('submitForReview')->assertRedirectToRoute('instructor.courses.index');
    $next = $course->submissions()->whereKeyNot($first->id)->sole();
    Livewire::actingAs($admin)->test(ViewCourse::class, ['record' => $course->id])
        ->assertSee(route('revisions.preview', $next->revision_id))
        ->assertSee('Bài tập truy vấn')->callAction('approveCourse')->assertHasNoActionErrors();
    Notification::assertSentTo($instructor, CourseApprovedNotification::class);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'published', 'published_revision_id' => $next->revision_id]);
    $this->get(route('catalog.index'))->assertSee($course->title);

    $student = User::factory()->create();
    $payment = startCourseCheckout($student, $course->refresh());
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    Livewire::actingAs($admin)->test(ListCourses::class)->callTableAction('unpublish', $course, data: ['reason' => 'Cập nhật'])
        ->assertHasNoTableActionErrors();
    $this->get(route('catalog.index'))->assertDontSee($course->title);
    Livewire::test(ListCourses::class)->callTableAction('delete', $course->refresh());
    Livewire::test(ListUsers::class)->callTableAction('delete', $student, data: ['confirm_delete' => true]);
    Livewire::test(ListInstructors::class)->callTableAction('delete', $instructor);
    $this->assertNotSoftDeleted($course);
    $this->assertNotSoftDeleted($student);
    $this->assertNotSoftDeleted($instructor);
    $this->assertDatabaseHas('enrollment_grants', ['payment_id' => $payment->id, 'revoked_at' => null]);

    $this->actingAs($student)->get(route('orders.payment.show', $payment->order->order_number))
        ->assertSee(route('learning.show', $course));
    $this->get(route('learning.show', $course))->assertOk()->assertSee('Bài tập truy vấn');
    Livewire::actingAs($admin)->test(ListCourses::class)->callTableAction('publish', $course)->assertHasNoTableActionErrors();
    $this->actingAs($student)->get(route('catalog.courses.show', $course))->assertSee('Bạn đã có quyền học khóa học này.');
    $this->get(route('catalog.index'))->assertSee($course->title);
});

test('a category created in the tree can be renamed, assigned to a course and removed after reclassification', function (): void {
    $admin = User::factory()->admin()->create();
    $parent = Category::factory()->create();
    Livewire::actingAs($admin)->test(CreateCategory::class)->fillForm([
        'name' => 'Lập trình', 'slug' => 'lap-trinh', 'parent_id' => $parent->id,
    ])->call('create')->assertHasNoFormErrors();
    $child = $parent->children()->sole();
    Livewire::test(EditCategory::class, ['record' => $child->id])->fillForm(['name' => 'Lập trình Web'])
        ->call('save')->assertHasNoFormErrors();
    Livewire::test(ListCategories::class)->assertSeeTextInOrder([$parent->name, 'Lập trình Web']);

    $course = Course::factory()->for($parent)->create();
    Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm([
        'category_id' => $child->id, 'title' => 'Lập trình Web thực hành',
    ])->call('save')->assertHasNoFormErrors();
    Livewire::test(ListCourses::class)->filterTable('category_id', $child->id)->filterTable('status', 'draft')
        ->assertCanSeeTableRecords([$course])->assertSeeText('Lập trình Web thực hành');
    Livewire::withoutLazyLoading();
    $this->get(CourseStats::getUrl())->assertSeeText('Lập trình Web');
    Livewire::test(EditCategory::class, ['record' => $child->id])->callAction('delete')->assertNotified();
    $this->assertModelExists($child);

    Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm(['category_id' => $parent->id])
        ->call('save')->assertHasNoFormErrors();
    Livewire::withQueryParams(['view' => 'table'])->test(ListCategories::class)
        ->searchTable('Lập trình Web')->assertCanSeeTableRecords([$child])
        ->callTableAction('delete', $child)->assertHasNoTableActionErrors();
    $this->assertModelMissing($child);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'category_id' => $parent->id]);
    Livewire::test(ListCourses::class)->callTableAction('delete', $course)->assertCanNotSeeTableRecords([$course]);
    $this->assertSoftDeleted($course);
});

test('bulk deletion leaves the whole selection intact when a verified purchase depends on one record', function (): void {
    configureTestCheckout();
    $admin = User::factory()->admin()->create();
    publishCheckoutPolicy($admin);
    $student = User::factory()->create();
    $course = checkoutCourse();
    $payment = startCourseCheckout($student, $course);
    $this->getJson(route('payments.vnpay.ipn', vnpayIpn($payment)))->assertJsonPath('RspCode', '00');
    $draft = Course::factory()->create();
    $unused = Category::factory()->create();
    $otherStudent = User::factory()->create();
    $otherInstructor = User::factory()->instructor()->create();

    Livewire::actingAs($admin)->test(ListUsers::class)
        ->callTableBulkAction('delete', [$student, $otherStudent], ['confirm_delete' => true])
        ->assertNotified('Không thể xóa do tài khoản có ràng buộc dữ liệu lịch sử.');
    Livewire::test(ListInstructors::class)
        ->callTableBulkAction('delete', [$course->instructor, $otherInstructor])
        ->assertNotified('Không thể xóa giảng viên đang có khóa học hoạt động.');
    Livewire::test(ListCourses::class)
        ->callTableBulkAction('delete', [$course, $draft])
        ->assertNotified('Không thể xóa khóa học đã có học viên. Vui lòng Unpublish.');
    Livewire::withQueryParams(['view' => 'table'])->test(ListCategories::class)
        ->callTableBulkAction('delete', [$course->category, $unused])
        ->assertNotified('Không thể xóa danh mục còn khóa học hoặc dữ liệu lịch sử.');

    foreach ([$course, $draft, $student, $otherStudent, $course->instructor, $otherInstructor] as $record) {
        $this->assertNotSoftDeleted($record);
    }
    $this->assertModelExists($course->category);
    $this->assertModelExists($unused);
    $this->actingAs($student)->get(route('orders.index'))->assertSeeText($payment->order->order_number);
    $this->get(route('catalog.courses.show', $course))->assertSee('Bạn đã có quyền học khóa học này.');
});
