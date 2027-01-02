<?php

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Livewire\Instructor\Curriculum;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Order;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseApprovedNotification;
use App\Notifications\CourseRejectedNotification;
use App\Policies\CoursePolicy;
use App\Services\CourseGovernance;
use App\Services\CoursePublicationValidator;
use App\Services\UserAccountGovernance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('course policy enforces active admin permissions and denies creation', function () {
    $policy = new CoursePolicy;
    $course = new Course;

    $activeAdmin = User::factory()->admin()->create(['status' => 'active']);
    $lockedAdmin = User::factory()->admin()->create(['status' => 'locked']);
    $instructor = User::factory()->instructor()->create(['status' => 'active']);
    $student = User::factory()->create(['role' => 'student', 'status' => 'active']);

    expect($policy->viewAny($activeAdmin))->toBeTrue()
        ->and($policy->view($activeAdmin, $course))->toBeTrue()
        ->and($policy->create($activeAdmin))->toBeFalse()
        ->and($policy->update($activeAdmin, $course))->toBeTrue()
        ->and($policy->delete($activeAdmin, $course))->toBeTrue()
        ->and($policy->deleteAny($activeAdmin))->toBeTrue()
        ->and($policy->approve($activeAdmin, $course))->toBeTrue()
        ->and($policy->reject($activeAdmin, $course))->toBeTrue()
        ->and($policy->publish($activeAdmin, $course))->toBeTrue()
        ->and($policy->unpublish($activeAdmin, $course))->toBeTrue();

    foreach ([$lockedAdmin, $instructor, $student] as $deniedUser) {
        expect($policy->viewAny($deniedUser))->toBeFalse()
            ->and($policy->view($deniedUser, $course))->toBeFalse()
            ->and($policy->create($deniedUser))->toBeFalse()
            ->and($policy->update($deniedUser, $course))->toBeFalse()
            ->and($policy->delete($deniedUser, $course))->toBeFalse()
            ->and($policy->approve($deniedUser, $course))->toBeFalse()
            ->and($policy->reject($deniedUser, $course))->toBeFalse()
            ->and($policy->publish($deniedUser, $course))->toBeFalse()
            ->and($policy->unpublish($deniedUser, $course))->toBeFalse();
    }
});

test('non-admin and locked admin cannot access course management routes', function (string $role, string $status) {
    $user = User::factory()->create([
        'role' => $role,
        'status' => $status,
    ]);

    $this->actingAs($user)
        ->get('/admin/courses')
        ->assertForbidden();
})->with([
    'student' => ['student', 'active'],
    'instructor' => ['instructor', 'active'],
    'locked admin' => ['admin', 'locked'],
]);

test('course lists use the full content width', function (array $parameters) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(CourseResource::getUrl('index', $parameters))
        ->assertSee('class="fi-main fi-width-full"', false);
})->with([
    'all courses' => [[]],
    'pending courses' => [['tab' => 'pending']],
]);

test('admin can view all non-deleted courses sorted by latest created_at and pending badge reflects submissions', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    $olderDraft = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Older Draft Course',
        'status' => 'draft',
        'created_at' => now()->subDays(5),
    ]);

    $newerPublished = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Newer Published Course',
        'status' => 'draft',
        'created_at' => now()->subDay(),
    ]);
    $publishedRevision = CourseRevision::factory()->for($newerPublished)->create();
    $newerPublished->forceFill([
        'status' => 'published',
        'published_revision_id' => $publishedRevision->id,
        'published_at' => now()->subDay(),
    ])->save();

    $unpublishedCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Unpublished Course',
        'status' => 'unpublished',
        'created_at' => now()->subDays(2),
    ]);

    $deletedCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Soft Deleted Course',
        'status' => 'draft',
    ]);
    $deletedCourse->delete();

    $pendingRevision = CourseRevision::factory()->for($olderDraft)->create();
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $olderDraft->id,
        'revision_id' => $pendingRevision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    $expectedPendingCount = CourseSubmission::query()
        ->where('status', 'pending')
        ->whereHas('course', fn ($q) => $q->whereNull('deleted_at'))
        ->count();

    $this->actingAs($admin);
    $pendingItem = collect(filament()->getPanel('admin')->getNavigationItems())->first(fn ($item) => $item->getLabel() === 'Chờ duyệt');

    expect(CourseResource::getNavigationBadge())->toBeNull()
        ->and($pendingItem->getBadge())->toBe((string) $expectedPendingCount);

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$newerPublished, $unpublishedCourse, $olderDraft], inOrder: true)
        ->assertCanNotSeeTableRecords([$deletedCourse])
        ->assertDontSee('Thêm khóa học');
});

test('admin can search courses by title or instructor name case-insensitively and dangerous input yields empty state', function () {
    $admin = User::factory()->admin()->create();
    $minh = User::factory()->instructor()->create(['name' => 'Nguyen Hoang Minh']);
    $linh = User::factory()->instructor()->create(['name' => 'Tran Ngoc Linh']);

    $laravelCourse = Course::factory()->for($minh, 'instructor')->create([
        'title' => 'Laravel Filament Architecture',
    ]);
    $figmaCourse = Course::factory()->for($linh, 'instructor')->create([
        'title' => 'Figma UI System',
    ]);

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->searchTable('FILAMENT')
        ->assertCanSeeTableRecords([$laravelCourse])
        ->assertCanNotSeeTableRecords([$figmaCourse])
        ->searchTable('ngoc linh')
        ->assertCanSeeTableRecords([$figmaCourse])
        ->assertCanNotSeeTableRecords([$laravelCourse])
        ->searchTable("';--<script>%%")
        ->assertCanNotSeeTableRecords([$laravelCourse, $figmaCourse])
        ->assertSee('Không tìm thấy khóa học nào phù hợp.');
});

test('admin can combine course filters with AND condition and reset filters', function () {
    $admin = User::factory()->admin()->create();
    $minh = User::factory()->instructor()->create(['name' => 'Giang Vien A']);
    $linh = User::factory()->instructor()->create(['name' => 'Giang Vien B']);
    $webCategory = Category::factory()->create(['name' => 'Web Dev']);
    $designCategory = Category::factory()->create(['name' => 'Design']);

    $target = Course::factory()->for($minh, 'instructor')->for($webCategory)->create([
        'title' => 'Target Course',
        'status' => 'draft',
    ]);
    $pendingRevision = CourseRevision::factory()->for($target)->create();
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $target->id,
        'revision_id' => $pendingRevision->id,
        'submitted_by' => $minh->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    $otherInstructor = Course::factory()->for($linh, 'instructor')->for($webCategory)->create([
        'title' => 'Other Instructor Course',
        'status' => 'draft',
    ]);
    $otherCategory = Course::factory()->for($minh, 'instructor')->for($designCategory)->create([
        'title' => 'Other Category Course',
        'status' => 'unpublished',
    ]);

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->filterTable('status', 'draft')
        ->filterTable('submission_status', 'pending')
        ->filterTable('category_id', (string) $webCategory->id)
        ->filterTable('instructor_id', (string) $minh->id)
        ->assertCanSeeTableRecords([$target])
        ->assertCanNotSeeTableRecords([$otherInstructor, $otherCategory])
        ->resetTableFilters()
        ->assertCanSeeTableRecords([$target, $otherInstructor, $otherCategory]);
});

test('admin can preview course curriculum and submission history on view page and non-existent course redirects', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create(['name' => 'Tran Van Giang']);
    $category = Category::factory()->create(['name' => 'Backend']);

    $course = Course::factory()->for($instructor, 'instructor')->for($category)->create([
        'title' => 'Enterprise Laravel Preview',
        'status' => 'draft',
        'price' => 500000,
    ]);

    $section = Section::factory()->for($course)->create([
        'title' => 'Chuong 1 Kien truc',
        'order_index' => 1,
    ]);
    Lesson::factory()->for($section)->create([
        'course_id' => $course->id,
        'title' => 'Bai 1 Service Layer',
        'media_type' => 'text',
        'content' => 'Noi dung huong dan chi tiet ve Service Layer.',
        'order_index' => 1,
    ]);

    $revision = CourseRevision::factory()->for($course)->create();
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $course->id,
        'revision_id' => $revision->id,
        'submitted_by' => $instructor->id,
        'status' => 'rejected',
        'submitted_at' => now()->subHour(),
        'reviewed_by' => $admin->id,
        'reviewed_at' => now()->subMinutes(30),
        'reason' => 'Thieu bai tap thuc hanh',
    ])->save();

    Livewire::actingAs($admin)
        ->test(ViewCourse::class, ['record' => $course->getRouteKey()])
        ->assertOk()
        ->assertSee('Enterprise Laravel Preview')
        ->assertSee('Chuong 1 Kien truc')
        ->assertSee('Bai 1 Service Layer')
        ->assertSee('Thieu bai tap thuc hanh');

    $this->actingAs($admin)
        ->get('/admin/courses/99999999')
        ->assertRedirect('/admin/courses');
});

test('reviewers compare submitted revisions and feedback without exposing draft content or private asset paths', function (): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['status' => 'draft']);
    $lesson = ['lesson_id' => '42', 'title' => 'Bài giữ nguyên tiêu đề', 'order_index' => 1];
    $chapter = ['section_id' => '10', 'title' => 'Tổng quan', 'order_index' => 1];
    $submit = function (string $title, array $lessons) use ($course, $chapter): CourseSubmission {
        $revision = CourseRevision::factory()->for($course)->create([
            'title' => $title, 'content_snapshot' => ['sections' => [[...$chapter, 'lessons' => $lessons]]],
        ]);

        return $course->submissions()->forceCreate([
            'revision_id' => $revision->id, 'submitted_by' => $course->instructor_id,
            'submitted_at' => now(), 'status' => 'pending',
        ]);
    };
    $first = $submit('Phiên bản ban đầu', [$lesson]);
    Livewire::actingAs($admin)->test(ViewCourse::class, ['record' => $course->id])->assertDontSeeText('So sánh phiên bản');
    $first->forceFill(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->saveOrFail();
    $course->forceFill(['status' => 'published', 'published_revision_id' => $first->revision_id])->saveOrFail();
    $rejected = $submit('Phiên bản cần sửa', [$lesson, ['lesson_id' => '43', 'title' => 'Bài cũ cần bỏ']]);
    $rejected->forceFill([
        'status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'reason' => 'Cần video minh họa.',
    ])->saveOrFail();
    $submit('Phiên bản đang xét', [
        [...$lesson, 'content' => 'Nội dung cập nhật', 'assets' => [['kind' => 'document', 'object_key' => 'private/lesson.pdf']]],
        ['lesson_id' => '44', 'title' => 'Bài bổ sung', 'assets' => [['kind' => 'video']]],
    ]);
    $course->update(['description' => 'Mô tả nháp sau khi gửi']);

    Livewire::test(ViewCourse::class, ['record' => $course->id])
        ->assertSeeText(['Bản đã duyệt · v1', 'Lần gửi trước · v2', 'Chờ duyệt · v3', 'Phiên bản ban đầu',
            'Lý do từ chối lần trước', 'Cần video minh họa.', 'Bài cũ cần bỏ', 'Bài bổ sung',
            'Đã sửa nội dung, tệp đính kèm', 'Chỉ xem chương và bài học thay đổi'])
        ->assertDontSee('private/lesson.pdf')->assertDontSeeText('Mô tả nháp sau khi gửi');
    Livewire::test(ListCourses::class)->mountTableAction('approve', $course)
        ->assertMountedActionModalSee(['So sánh phiên bản · v3', 'Cần video minh họa.', 'Bài cũ cần bỏ'])
        ->assertMountedActionModalDontSee('private/lesson.pdf');
});

test('admin can edit course metadata and validation rejects invalid pricing', function () {
    $admin = User::factory()->admin()->create();
    $oldCategory = Category::factory()->create(['name' => 'Old Cat']);
    $newCategory = Category::factory()->create(['name' => 'New Cat']);
    $course = Course::factory()->for($oldCategory)->create([
        'title' => 'Original Course Title',
        'price' => 300000,
        'sale_price' => null,
        'level' => 'beginner',
    ]);

    Livewire::actingAs($admin)
        ->test(EditCourse::class, ['record' => $course->getRouteKey()])
        ->fillForm([
            'title' => 'Invalid Price Course',
            'price' => -100,
            'sale_price' => 50000,
        ])
        ->call('save')
        ->assertHasFormErrors(['price']);

    expect($course->fresh()->title)->toBe('Original Course Title');

    Livewire::actingAs($admin)
        ->test(EditCourse::class, ['record' => $course->getRouteKey()])
        ->fillForm([
            'price' => 300000,
            'sale_price' => 350000,
        ])
        ->call('save')
        ->assertHasFormErrors(['sale_price']);

    Livewire::actingAs($admin)
        ->test(EditCourse::class, ['record' => $course->getRouteKey()])
        ->fillForm([
            'title' => 'Updated Course Title',
            'slug' => $course->slug,
            'category_id' => $newCategory->id,
            'level' => 'intermediate',
            'price' => 450000,
            'sale_price' => 399000,
            'short_description' => 'Mo ta ngan da duoc cap nhat.',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(CourseResource::getUrl('view', ['record' => $course]));

    $updated = $course->fresh();

    expect($updated->title)->toBe('Updated Course Title')
        ->and($updated->category_id)->toBe($newCategory->id)
        ->and($updated->level)->toBe('intermediate')
        ->and($updated->price)->toBe('450000.00')
        ->and($updated->sale_price)->toBe('399000.00');

    $updateLog = AuditLog::query()
        ->where('course_id', $course->id)
        ->where('action', 'course.updated')
        ->latest('id')
        ->first();

    expect($updateLog)->not->toBeNull()
        ->and($updateLog->actor_id)->toBe($admin->id);
});

test('admin edits create a public revision without exposing instructor drafts or rewriting past purchases', function (): void {
    Notification::fake();
    config(['course-basic.thumbnail_disk' => 'local']);
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['title' => 'Bản đang bán', 'description' => 'Mô tả cũ']);
    $lesson = Lesson::factory()->for(Section::factory()->for($course))->create(['title' => 'Bài đã duyệt']);
    $service = app(CourseGovernance::class);
    $submission = $service->submit($course->instructor, $course, 1);
    $service->approve($admin, $course, $submission);
    $order = Order::factory()->forCourse($course->refresh(), User::factory()->create())->create();
    $course->update(['short_description' => 'Nháp giảng viên']);
    $lesson->update(['title' => 'Bài chưa duyệt']);
    $category = Category::factory()->create(['name' => 'Danh mục mới']);

    $stale = Livewire::actingAs($admin)->test(EditCourse::class, ['record' => $course->id]);
    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm([
            'title' => 'Tên sau kiểm duyệt', 'description' => 'Mô tả mới', 'category_id' => $category->id,
            'thumbnail' => UploadedFile::fake()->image('cover.png'),
        ])->call('save')->assertHasNoFormErrors();

    $public = $course->refresh()->publishedRevision;
    expect($public->id)->not->toBe($submission->revision_id)
        ->and($public->created_by)->toBe($admin->id)
        ->and($public->content_snapshot['sections'])->toBe($submission->revision->content_snapshot['sections'])
        ->and($public->category_id)->toBe($category->id)
        ->and($course->short_description)->toBe('Nháp giảng viên')
        ->and($order->fresh()->purchasedRevision->title)->toBe('Bản đang bán');
    $this->get(route('catalog.courses.show', $course))->assertSeeText('Tên sau kiểm duyệt')
        ->assertSeeText('Mô tả mới')->assertSeeText('Bài đã duyệt')
        ->assertDontSeeText('Nháp giảng viên')->assertDontSeeText('Bài chưa duyệt');
    $this->get(route('catalog.courses.thumbnail', $course))->assertOk();
    Livewire::test(ViewCourse::class, ['record' => $course->id])->assertSee('Tên sau kiểm duyệt')->assertSee($public->thumbnail);
    $stale->fillForm(['title' => 'Ghi đè', 'thumbnail' => UploadedFile::fake()->image('stale.png')])
        ->call('save')->assertHasFormErrors(['title']);
    expect(Storage::disk('local')->allFiles('course-thumbnails'))->toBe([$public->thumbnail]);
    $service->unpublish($admin, $course);
    $service->publish($admin, $course);
    expect($course->fresh()->published_revision_id)->toBe($public->id);
});

test('admin fixes to the approved revision preserve the instructor review status', function (bool $rejected): void {
    Notification::fake();
    config(['course-basic.enabled' => true]);
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['title' => 'Đã công khai']);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $first = $service->submit($course->instructor, $course, 1);
    $service->approve($admin, $course, $first);
    $course->refresh()->forceFill(['title' => 'Bản giảng viên gửi', 'content_version' => 2])->saveOrFail();
    $second = $service->submit($course->instructor, $course->fresh(), 2);
    if ($rejected) {
        $service->reject($admin, $course, 'Bổ sung nội dung', $second);
    }

    Livewire::actingAs($admin)->test(EditCourse::class, ['record' => $course->id])
        ->assertFormSet(['title' => 'Đã công khai'])
        ->fillForm(['description' => 'Mô tả đã kiểm tra'])->call('save')->assertHasNoFormErrors();

    $course->refresh();
    expect($course->latestSubmission->id)->toBe($second->id)
        ->and($course->latestSubmission->status)->toBe($rejected ? 'rejected' : 'pending')
        ->and($course->hasPendingSubmission())->toBe(! $rejected)
        ->and($course->title)->toBe('Bản giảng viên gửi')
        ->and($course->publishedRevision->title)->toBe('Đã công khai')
        ->and($course->publishedRevision->content_snapshot['description'])->toBe('Mô tả đã kiểm tra')
        ->and($second->fresh()->revision->title)->toBe('Bản giảng viên gửi');

    $this->actingAs($course->instructor)->get(route('instructor.courses.index', [
        'review_status' => $rejected ? 'rejected' : 'pending',
    ]))->assertOk()->assertSee('Bản giảng viên gửi');
})->with(['pending' => false, 'rejected' => true]);

test('admin price edits cannot make a published course unpayable or change its revision', function (): void {
    $course = Course::factory()->create(['price' => 50000]);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill(['status' => 'published', 'published_revision_id' => $revision->id])->save();

    Livewire::actingAs(User::factory()->admin()->create())->test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['sale_price' => 4999, 'title' => 'Không được lưu'])->call('save')->assertHasFormErrors(['sale_price'])
        ->fillForm(['sale_price' => 5000, 'title' => $course->title])->call('save')->assertHasNoFormErrors();

    expect($course->fresh()->sale_price)->toBe('5000.00')
        ->and($course->fresh()->published_revision_id)->toBe($revision->id);
    expect($course->auditLogs()->where('action', 'course.updated')->count())->toBe(1);
});

test('admin approving pending submission auto-publishes course and records audit logs', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create([
        'status' => 'draft',
        'price' => 500000,
    ]);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $revision = CourseRevision::factory()->for($course)->create([
        'content_snapshot' => app(CourseGovernance::class)->buildContentSnapshot($course),
    ]);
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $course->id,
        'revision_id' => $revision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableAction('approve', $course)
        ->assertHasNoTableActionErrors();

    $freshCourse = $course->fresh();
    $freshSubmission = $submission->fresh();

    expect($freshSubmission->status)->toBe('approved')
        ->and($freshSubmission->reviewed_by)->toBe($admin->id)
        ->and($freshSubmission->reviewed_at)->not->toBeNull()
        ->and($freshCourse->status)->toBe('published')
        ->and($freshCourse->published_revision_id)->toBe($revision->id)
        ->and($freshCourse->published_at)->not->toBeNull();

    expect(AuditLog::query()->where('course_id', $course->id)->where('action', 'course.approved')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('course_id', $course->id)->where('action', 'course.published')->exists())->toBeTrue();
});

test('admin rejecting pending submission requires reason and preserves published status for v2 submissions', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    $draftCourse = Course::factory()->for($instructor, 'instructor')->create(['status' => 'draft']);
    $draftRevision = CourseRevision::factory()->for($draftCourse)->create();
    $draftSubmission = new CourseSubmission;
    $draftSubmission->forceFill([
        'course_id' => $draftCourse->id,
        'revision_id' => $draftRevision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableAction('reject', $draftCourse, data: ['reason' => ''])
        ->assertHasTableActionErrors(['reason' => 'required']);

    expect($draftSubmission->fresh()->status)->toBe('pending');

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableAction('reject', $draftCourse, data: ['reason' => 'Noi dung chua day du'])
        ->assertHasNoTableActionErrors();

    expect($draftSubmission->fresh()->status)->toBe('rejected')
        ->and($draftSubmission->fresh()->reason)->toBe('Noi dung chua day du')
        ->and($draftCourse->fresh()->status)->toBe('draft');

    $publishedCourse = Course::factory()->for($instructor, 'instructor')->create(['status' => 'draft']);
    $v1 = CourseRevision::factory()->for($publishedCourse)->create(['version_no' => 1]);
    $publishedCourse->forceFill([
        'status' => 'published',
        'published_revision_id' => $v1->id,
        'published_at' => now()->subDay(),
    ])->save();

    $v2 = CourseRevision::factory()->for($publishedCourse)->create(['version_no' => 2]);
    $v2Submission = new CourseSubmission;
    $v2Submission->forceFill([
        'course_id' => $publishedCourse->id,
        'revision_id' => $v2->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    Livewire::actingAs($admin)
        ->test(ViewCourse::class, ['record' => $publishedCourse->getRouteKey()])
        ->callAction('rejectCourse', data: ['reason' => 'Video cap nhat bi loi am thanh'])
        ->assertHasNoActionErrors();

    expect($v2Submission->fresh()->status)->toBe('rejected')
        ->and($publishedCourse->fresh()->status)->toBe('published')
        ->and($publishedCourse->fresh()->published_revision_id)->toBe($v1->id);
});

test('approve and reject fail cleanly when course or pending submission no longer exists', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['status' => 'draft']);

    $governance = app(CourseGovernance::class);

    expect(fn () => $governance->approve($admin, $course))
        ->toThrow(InvalidArgumentException::class, 'Khóa học không còn tồn tại hoặc đã thay đổi.')
        ->and(fn () => $governance->reject($admin, $course, 'Ly do'))
        ->toThrow(InvalidArgumentException::class, 'Khóa học không còn tồn tại hoặc đã thay đổi.');

    $pending = $course->submissions()->forceCreate([
        'revision_id' => CourseRevision::factory()->for($course)->create()->id,
        'submitted_by' => $course->instructor_id, 'status' => 'pending', 'submitted_at' => now(),
    ]);
    $course->delete();
    expect(fn () => $governance->approve($admin, $course, $pending))
        ->toThrow(InvalidArgumentException::class, 'Khóa học không còn tồn tại hoặc đã thay đổi.');
    $this->assertDatabaseHas('course_submissions', ['id' => $pending->id, 'status' => 'pending']);
});

test('a stale approval cannot publish a rejected submission or approve the replacement submission', function (): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['status' => 'draft']);
    $revision = CourseRevision::factory()->for($course)->create();
    $attributes = ['submitted_by' => $course->instructor_id, 'status' => 'pending', 'submitted_at' => now()];
    $original = $course->submissions()->forceCreate([...$attributes, 'revision_id' => $revision->id]);
    $service = app(CourseGovernance::class);
    $service->reject($admin, $course, 'Cần cập nhật bài học.', $original);
    $replacement = $course->submissions()->forceCreate([
        ...$attributes, 'revision_id' => CourseRevision::factory()->for($course)->create()->id,
    ]);
    Notification::fake();

    expect(fn () => $service->approve($admin, $course, $original))
        ->toThrow(InvalidArgumentException::class, 'Khóa học không còn tồn tại hoặc đã thay đổi.');

    $this->assertDatabaseHas('course_submissions', ['id' => $original->id, 'status' => 'rejected']);
    $this->assertDatabaseHas('course_submissions', ['id' => $replacement->id, 'status' => 'pending', 'reviewed_by' => null]);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'draft', 'published_revision_id' => null]);
    $this->assertDatabaseMissing('audit_logs', ['course_id' => $course->id, 'action' => 'course.approved']);
    Notification::assertNothingSent();
});

test('invalid course prices leave both the previous price and audit trail intact', function (string $field, string $value, string $rule): void {
    $course = Course::factory()->create(['price' => 1000, 'sale_price' => null]);

    Livewire::actingAs(User::factory()->admin()->create())->test(EditCourse::class, ['record' => $course->id])
        ->fillForm([$field => $value])->call('save')->assertHasFormErrors([$field => $rule]);

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'price' => 1000, 'sale_price' => null]);
    $this->assertDatabaseMissing('audit_logs', ['course_id' => $course->id, 'action' => 'course.updated']);
})->with([
    'fractional list price' => ['price', '999.5', 'integer'],
    'fractional sale price' => ['sale_price', '499.5', 'integer'],
    'zero sale price' => ['sale_price', '0', 'min'],
    'sale at list price' => ['sale_price', '1000', 'lt'],
]);

test('only a complete instructor submission can be approved and republished', function (): void {
    config(['course-basic.enabled' => true]);
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['status' => 'draft', 'price' => 200000]);
    $service = app(CourseGovernance::class);

    Livewire::actingAs($course->instructor)->test(Curriculum::class, ['course' => $course])
        ->call('submitForReview')->assertHasErrors('submission');

    $section = Section::factory()->for($course)->create(['order_index' => 1]);
    Livewire::test(Curriculum::class, ['course' => $course])
        ->call('submitForReview')->assertHasErrors('submission');

    $videoLesson = Lesson::factory()->for($section)->create([
        'course_id' => $course->id,
        'media_type' => 'video',
        'content' => null,
        'order_index' => 1,
    ]);

    Livewire::test(Curriculum::class, ['course' => $course])
        ->call('submitForReview')->assertHasErrors('submission')
        ->assertSee('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');
    $this->assertDatabaseMissing('course_revisions', ['course_id' => $course->id]);
    $this->assertDatabaseMissing('audit_logs', ['course_id' => $course->id]);

    $path = 'lesson-assets/'.$course->id.'/video/'.str_repeat('a', 40).'.mp4';
    Storage::disk('local')->put($path, str_repeat('v', 1024));
    $asset = new LessonAsset;
    $asset->forceFill([
        'lesson_id' => $videoLesson->id,
        'kind' => 'video',
        'storage_disk' => 'local',
        'object_key' => $path,
        'original_name' => 'lesson-1.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => 1024,
        'sha256' => str_repeat('a', 64),
        'order_index' => 1,
    ])->save();

    Livewire::actingAs($admin)->test(ListCourses::class)->assertTableActionHidden('publish', $course);
    expect(fn () => $service->publish($admin, $course))->toThrow(InvalidArgumentException::class);

    Livewire::actingAs($course->instructor)->test(Curriculum::class, ['course' => $course])
        ->assertSee('Gửi duyệt')->call('submitForReview')->assertRedirectToRoute('instructor.courses.index');
    $submission = $course->submissions()->sole();
    $this->assertDatabaseHas('course_submissions', ['id' => $submission->id, 'status' => 'pending', 'submitted_by' => $course->instructor_id]);
    $this->assertDatabaseHas('audit_logs', ['course_id' => $course->id, 'action' => 'course.submitted', 'submission_id' => $submission->id]);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'draft', 'published_revision_id' => null]);
    expect(fn () => $service->publish($admin, $course))->toThrow(InvalidArgumentException::class);

    Livewire::actingAs($admin)->test(ListCourses::class)
        ->assertTableActionHidden('publish', $course)
        ->callTableAction('approve', $course)->assertNotified('Đã duyệt khóa học.');
    $published = $course->refresh();
    expect($published->status)->toBe('published')
        ->and($published->published_revision_id)->toBe($submission->revision_id)
        ->and($published->published_at)->not->toBeNull();

    $service->unpublish($admin, $course);
    $course->update(['title' => 'Tên nháp chưa duyệt']);
    $section->update(['title' => 'Chương nháp chưa duyệt']);
    Livewire::test(ViewCourse::class, ['record' => $course->id])
        ->assertSee($submission->revision->title)
        ->assertDontSee('Chương nháp chưa duyệt')
        ->callAction('publishCourse')->assertNotified('Xuất bản khóa học thành công.');

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'published', 'published_revision_id' => $submission->revision_id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'course.published', 'from_status' => 'unpublished', 'submission_id' => $submission->id]);
    expect($course->revisions()->count())->toBe(1);

    $unpublished = $service->unpublish($admin, $course);
    Storage::disk('local')->delete($path);
    Livewire::test(ListCourses::class)->callTableAction('publish', $unpublished)
        ->assertNotified('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'unpublished', 'published_revision_id' => $submission->revision_id]);
    expect($course->auditLogs()->where('action', 'course.published')->count())->toBe(2);
});

test('publication accepts free courses and supported effective VNPAY prices', function (int $price, ?int $sale): void {
    Notification::fake();
    $course = Course::factory()->create(['price' => $price, 'sale_price' => $sale]);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $submission = $service->submit($course->instructor, $course, 1);

    $service->approve(User::factory()->admin()->create(), $course, $submission);

    expect($course->fresh()->status)->toBe('published');
})->with([[0, null], [5000, null], [1000000001, 1000000000]]);

test('an unpublished paid course cannot be sold again after the owner leaves the instructor role', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['price' => 50000, 'sale_price' => null]);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $service->approve($admin, $course, $service->submit($course->instructor, $course, 1));
    $hidden = $service->unpublish($admin, $course);
    app(UserAccountGovernance::class)->changeRole($admin, $course->instructor, 'student');
    expect(fn () => $service->publish($admin, $hidden))->toThrow(InvalidArgumentException::class, 'giảng viên');
    expect($course->fresh()->status)->toBe('unpublished');
});

test('an unsupported effective price blocks submission approval and republication', function (int $price, ?int $sale): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['price' => $price, 'sale_price' => $sale]);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $invalid = ['price' => $price, 'sale_price' => $sale];
    $valid = ['price' => 50000, 'sale_price' => null];

    expect(fn () => $service->submit($course->instructor, $course, 1))->toThrow(InvalidArgumentException::class, 'VNPAY');
    expect($course->submissions()->exists())->toBeFalse();
    $course->update($valid);
    $submission = $service->submit($course->instructor, $course->refresh(), 1);
    $course->update($invalid);
    expect(fn () => $service->approve($admin, $course, $submission))->toThrow(InvalidArgumentException::class, 'VNPAY');
    expect($submission->fresh()->status)->toBe('pending');
    $course->update($valid);
    $service->approve($admin, $course, $submission);
    $hidden = $service->unpublish($admin, $course);
    $hidden->update($invalid);
    expect(fn () => $service->publish($admin, $hidden))->toThrow(InvalidArgumentException::class, 'VNPAY');
    expect($hidden->fresh()->status)->toBe('unpublished');
})->with([[4999, null], [1000000001, null], [50000, 4999]]);

test('publication checks whole VND prices without rounding large discounts', function (): void {
    $validator = app(CoursePublicationValidator::class);
    $course = Course::factory()->make(['currency' => 'VND', 'price' => '99999999999999999', 'sale_price' => '99999999999999998']);
    $validator->assertValidPricing($course);

    $course->sale_price = $course->price;
    expect(fn () => $validator->assertValidPricing($course))->toThrow(InvalidArgumentException::class, 'Giá khuyến mãi khóa học không hợp lệ.');
    $course->price = '200000.50';
    expect(fn () => $validator->assertValidPricing($course))->toThrow(InvalidArgumentException::class, 'Giá khóa học không hợp lệ.');
});

test('an invalid submitted revision never replaces the public course even if the draft is ready', function (array $sections): void {
    Storage::fake('local');
    Notification::fake();
    $course = Course::factory()->create();
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $public = CourseRevision::factory()->for($course)->create();
    $course->forceFill(['published_revision_id' => $public->id, 'status' => 'published'])->save();
    $revision = CourseRevision::factory()->for($course)->create(['content_snapshot' => ['sections' => $sections]]);
    $submission = $course->submissions()->forceCreate([
        'revision_id' => $revision->id, 'submitted_by' => $course->instructor_id,
        'status' => 'pending', 'submitted_at' => now(),
    ]);

    Livewire::actingAs(User::factory()->admin()->create())->test(ListCourses::class)
        ->callTableAction('approve', $course)
        ->assertNotified('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'published', 'published_revision_id' => $public->id]);
    $this->assertDatabaseHas('course_submissions', ['id' => $submission->id, 'status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null]);
    $this->assertDatabaseMissing('audit_logs', ['submission_id' => $submission->id]);
    Notification::assertNothingSent();
})->with([
    'empty course' => [[]],
    'empty section' => [[['lessons' => []]]],
    'malformed lessons' => [[['lessons' => 'invalid']]],
    'empty lesson after valid lesson' => [[['lessons' => [['media_type' => 'text', 'content' => 'Học PHP'], []]]]],
    'empty HTML' => [[['lessons' => [['media_type' => 'text', 'content' => '<p>&nbsp;<br></p>']]]]],
    'unknown media' => [[['lessons' => [['media_type' => 'audio', 'content' => 'test']]]]],
    'document only' => [[['lessons' => [['media_type' => 'video', 'assets' => [['kind' => 'document']]]]]]],
    'missing video file' => [[['lessons' => [['media_type' => 'video', 'assets' => [
        ['kind' => 'video', 'storage_disk' => 'local', 'object_key' => 'missing.mp4', 'size_bytes' => 1024],
    ]]]]]],
]);

test('a reviewer locked after opening the course cannot approve or reject it', function (): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $pending = $service->submit($course->instructor, $course, 1);
    User::query()->whereKey($admin->id)->update(['status' => 'locked']);
    Notification::fake();

    expect(fn () => $service->approve($admin, $course, $pending))
        ->toThrow(InvalidArgumentException::class, 'Chỉ quản trị viên đang hoạt động mới được phép thực thi.')
        ->and(fn () => $service->reject($admin, $course, 'Cần sửa lại.', $pending))
        ->toThrow(InvalidArgumentException::class, 'Chỉ quản trị viên đang hoạt động mới được phép thực thi.');

    $this->assertDatabaseHas('course_submissions', ['id' => $pending->id, 'status' => 'pending', 'reviewed_by' => null]);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'draft', 'published_revision_id' => null]);
    $this->assertDatabaseMissing('audit_logs', ['submission_id' => $pending->id, 'actor_id' => $admin->id]);
    Notification::assertNothingSent();
});

test('a stale list confirmation cannot review a replacement submission', function (string $action): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $original = $service->submit($course->instructor, $course, 1);
    $page = Livewire::actingAs($admin)->test(ListCourses::class)->mountTableAction($action, $course);
    $service->reject($admin, $course, 'Chỉnh lại tiêu đề.', $original);
    $course->update(['title' => 'Tiêu đề mới']);
    $replacement = $service->submit($course->instructor, $course, 1);
    Notification::fake();

    if ($action === 'reject') {
        $page->setTableActionData(['reason' => 'Lý do cho bản cũ']);
    }
    $page->callMountedTableAction()->assertNotified('Khóa học không còn tồn tại hoặc đã thay đổi.');

    $this->assertDatabaseHas('course_submissions', ['id' => $replacement->id, 'status' => 'pending', 'reviewed_by' => null]);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'draft']);
    Notification::assertNothingSent();
})->with(['approve', 'reject']);

test('an old republish confirmation cannot publish a different approved version', function (): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $service->approve($admin, $course, $service->submit($course->instructor, $course, 1));
    $course = $service->unpublish($admin, $course);
    $page = Livewire::actingAs($admin)->test(ListCourses::class)->mountTableAction('publish', $course);
    $course->update(['title' => 'Nội dung phiên bản 2']);
    $next = $service->submit($course->instructor, $course, 1);
    $service->approve($admin, $course, $next);
    $service->unpublish($admin, $course);

    $page->callMountedTableAction()->assertNotified('Khóa học không còn tồn tại hoặc đã thay đổi.');

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'unpublished', 'published_revision_id' => $next->revision_id]);
});

test('republication requires approval of the exact stored revision and never removes a block', function (): void {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $service = app(CourseGovernance::class);
    $submission = $service->submit($course->instructor, $course, 1);
    $service->reject($admin, $course, 'Bổ sung bài tập.', $submission);
    $course->forceFill(['status' => 'unpublished', 'published_revision_id' => $submission->revision_id])->save();

    Livewire::actingAs($admin)->test(ListCourses::class)->assertTableActionHidden('publish', $course);
    expect(fn () => $service->publish($admin, $course))->toThrow(InvalidArgumentException::class);
    $course->update(['title' => 'Bản cập nhật']);
    $next = $service->submit($course->instructor, $course, 1);
    $course->forceFill(['blocked_at' => now(), 'blocked_by' => $admin->id, 'block_reason' => 'Vi phạm'])->save();
    expect(fn () => $service->approve($admin, $course, $next))->toThrow(InvalidArgumentException::class);
    $this->assertDatabaseHas('course_submissions', ['id' => $next->id, 'status' => 'pending']);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'unpublished', 'blocked_by' => $admin->id]);
    $this->assertDatabaseMissing('audit_logs', ['course_id' => $course->id, 'action' => 'course.published']);
});

test('admin can unpublish a published course with reason while preserving student enrollments', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'draft']);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now()->subDay(),
    ])->save();

    DB::table('enrollments')->insert([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now()->subHours(2),
        'created_at' => now()->subHours(2),
        'updated_at' => now()->subHours(2),
    ]);

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableAction('unpublish', $course, data: ['reason' => 'Can cap nhat noi dung'])
        ->assertHasNoTableActionErrors();

    expect($course->fresh()->status)->toBe('unpublished')
        ->and($course->fresh()->published_revision_id)->toBe($revision->id)
        ->and(DB::table('enrollments')->where('course_id', $course->id)->exists())->toBeTrue();

    $log = AuditLog::query()
        ->where('course_id', $course->id)
        ->where('action', 'course.unpublished')
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->reason)->toBe('Can cap nhat noi dung');
});

test('admin can soft-delete clean courses and cannot delete courses with enrollments or orders', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();

    $cleanCourse = Course::factory()->create(['status' => 'draft']);
    $enrolledCourse = Course::factory()->create(['status' => 'draft']);
    $orderedCourse = Course::factory()->create(['status' => 'draft', 'price' => 300000]);

    $enrolledRevision = CourseRevision::factory()->for($enrolledCourse)->create();
    $enrolledCourse->forceFill([
        'status' => 'published',
        'published_revision_id' => $enrolledRevision->id,
    ])->save();
    DB::table('enrollments')->insert([
        'user_id' => $student->id,
        'course_id' => $enrolledCourse->id,
        'enrolled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $orderedRevision = CourseRevision::factory()->for($orderedCourse)->create();
    $orderedCourse->forceFill([
        'status' => 'published',
        'published_revision_id' => $orderedRevision->id,
    ])->save();
    Order::factory()->forCourse($orderedCourse->fresh(), $student)->create();

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableAction('delete', $cleanCourse)
        ->assertHasNoTableActionErrors();

    expect($cleanCourse->fresh()->deleted_at)->not->toBeNull();

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableAction('delete', $enrolledCourse)
        ->callTableAction('delete', $orderedCourse);

    expect($enrolledCourse->fresh()->deleted_at)->toBeNull()
        ->and($orderedCourse->fresh()->deleted_at)->toBeNull();

    Livewire::actingAs($admin)
        ->test(ListCourses::class)
        ->callTableBulkAction('delete', [$orderedCourse]);

    expect($orderedCourse->fresh()->deleted_at)->toBeNull();
});

test('pending courses tab and navigation filter only courses with pending submissions', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    $pendingCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Pending Review Course',
        'status' => 'draft',
    ]);
    $pendingRevision = CourseRevision::factory()->for($pendingCourse)->create();
    $pendingSubmission = new CourseSubmission;
    $pendingSubmission->forceFill([
        'course_id' => $pendingCourse->id,
        'revision_id' => $pendingRevision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    $draftCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Plain Draft Course',
        'status' => 'draft',
    ]);

    Livewire::actingAs($admin)
        ->test(ListCourses::class, ['activeTab' => 'pending'])
        ->assertCanSeeTableRecords([$pendingCourse])
        ->assertCanNotSeeTableRecords([$draftCourse]);

    $this->actingAs($admin)
        ->get('/admin/courses?tab=pending')
        ->assertOk()
        ->assertSee('Pending Review Course')
        ->assertSee(route('filament.admin.resources.courses.index', ['tab' => 'pending'], false));
});

test('approving pending course notifies instructor via database and mail channels', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Approved Notification Course',
        'status' => 'draft',
        'price' => 450000,
    ]);
    Lesson::factory()->for(Section::factory()->for($course))->create();
    $revision = CourseRevision::factory()->for($course)->create([
        'title' => 'Tên phiên bản được duyệt',
        'content_snapshot' => app(CourseGovernance::class)->buildContentSnapshot($course),
    ]);
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $course->id,
        'revision_id' => $revision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    Notification::fake();

    app(CourseGovernance::class)->approve($admin, $course);

    Notification::assertSentTo(
        $instructor,
        CourseApprovedNotification::class,
        function (CourseApprovedNotification $notification, array $channels) use ($course, $submission, $instructor): bool {
            return $channels === ['database', 'mail']
                && $notification->course->id === $course->id
                && $notification->toMail($instructor)->subject === 'Khóa học đã được duyệt: Tên phiên bản được duyệt'
                && $notification->toArray($instructor)['course_title'] === 'Tên phiên bản được duyệt'
                && $notification->submission->id === $submission->id;
        },
    );
});

test('rejecting pending course persists feedback notification and notifies instructor with reason', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Rejected Notification Course',
        'status' => 'draft',
    ]);
    $revision = CourseRevision::factory()->for($course)->create(['title' => 'Tên phiên bản bị từ chối']);
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $course->id,
        'revision_id' => $revision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->save();

    app(CourseGovernance::class)->reject($admin, $course, 'Can bo sung bai tap thuc hanh');

    $dbNotification = $instructor->notifications()->latest('created_at')->first();

    expect($dbNotification)->not->toBeNull()
        ->and($dbNotification->type)->toBe(CourseRejectedNotification::class)
        ->and($dbNotification->data['course_id'])->toBe($course->id)
        ->and($dbNotification->data['course_title'])->toBe('Tên phiên bản bị từ chối')
        ->and($dbNotification->data['status'])->toBe('rejected')
        ->and($dbNotification->data['reason'])->toBe('Can bo sung bai tap thuc hanh');
});

test('the admin previews and approves the submitted revision even after the draft changes', function (): void {
    $course = Course::factory()->create(['title' => 'Bản hiện tại']);
    $section = Section::factory()->for($course)->create(['title' => 'Chương sửa sau khi gửi']);
    $snapshot = ['sections' => [[
        'order_index' => 1, 'title' => 'Chương đã gửi', 'description' => null,
        'lessons' => [['order_index' => 1, 'title' => 'Bài đã gửi', 'media_type' => 'text', 'duration' => 0, 'content' => 'Nội dung đã gửi', 'assets' => []]],
    ]]];
    $revision = CourseRevision::factory()->for($course)->create(['title' => 'Phiên bản đã gửi', 'content_snapshot' => $snapshot]);
    $submitted = $course->submissions()->forceCreate(['revision_id' => $revision->id, 'submitted_by' => $course->instructor_id, 'status' => 'pending', 'submitted_at' => now()]);
    Livewire::actingAs(User::factory()->admin()->create())->test(ListCourses::class)
        ->mountTableAction('approve', $course)
        ->assertMountedActionModalSee(['Phiên bản đã gửi', 'Chương đã gửi', 'Nội dung đã gửi'])
        ->assertMountedActionModalDontSee($section->title);
    $page = Livewire::actingAs(User::factory()->admin()->create())->test(ViewCourse::class, ['record' => $course->id])
        ->assertSee('Phiên bản đã gửi')->assertSee('Chương đã gửi')->assertSee('Nội dung đã gửi')->assertDontSee($section->title);

    $newRevision = CourseRevision::factory()->for($course)->create();
    $next = $course->submissions()->forceCreate(['revision_id' => $newRevision->id, 'submitted_by' => $course->instructor_id, 'status' => 'pending', 'submitted_at' => now()]);
    $page->callAction('approveCourse');
    expect($submitted->fresh()->status)->toBe('approved')->and($next->fresh()->status)->toBe('pending')
        ->and($course->fresh()->published_revision_id)->toBe($revision->id);
});
