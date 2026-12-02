<?php

use App\Filament\Resources\Instructors\Pages\CreateInstructor;
use App\Filament\Resources\Instructors\Pages\EditInstructor;
use App\Filament\Resources\Instructors\Pages\ListInstructors;
use App\Filament\Resources\Instructors\Pages\ViewInstructor;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('admin can list instructors and only see instructor accounts', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create([
        'name' => 'Tran Van Giang Vien',
        'email' => 'instructor.list@learnova.test',
    ]);
    $student = User::factory()->create([
        'name' => 'Le Thi Hoc Vien',
        'email' => 'student.list@learnova.test',
        'role' => 'student',
    ]);

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$instructor])
        ->assertCanNotSeeTableRecords([$student, $admin]);
});

test('admin can create an instructor from filament create page', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateInstructor::class)
        ->fillForm([
            'name' => 'Nguyen Van Giang Vien',
            'email' => 'instructor.create.test@learnova.test',
            'password' => 'SecretPass123!',
            'phone' => '0912345678',
            'role' => 'instructor',
            'status' => 'active',
            'experience' => '5 năm kinh nghiệm Laravel và Filament',
            'bio' => 'Giảng viên lập trình web thực chiến.',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $instructor = User::query()
        ->where('email', 'instructor.create.test@learnova.test')
        ->first();

    expect($instructor)->not->toBeNull()
        ->and($instructor->name)->toBe('Nguyen Van Giang Vien')
        ->and($instructor->role)->toBe('instructor')
        ->and($instructor->status)->toBe('active')
        ->and($instructor->phone)->toBe('0912345678')
        ->and($instructor->experience)->toBe('5 năm kinh nghiệm Laravel và Filament')
        ->and($instructor->bio)->toBe('Giảng viên lập trình web thực chiến.');
});

test('admin cannot create an instructor with duplicate email or missing required fields', function () {
    $admin = User::factory()->admin()->create();
    $existing = User::factory()->instructor()->create([
        'email' => 'duplicate.instructor@learnova.test',
    ]);

    Livewire::actingAs($admin)
        ->test(CreateInstructor::class)
        ->fillForm([
            'name' => '',
            'email' => $existing->email,
            'password' => '',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'name' => 'required',
            'email' => 'unique',
            'password' => 'required',
        ]);
});

test('admin can view instructor details', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create([
        'name' => 'Pham Minh Tri',
        'email' => 'instructor.view@learnova.test',
        'experience' => 'Chuyên gia hệ thống phân tán',
    ]);

    Livewire::actingAs($admin)
        ->test(ViewInstructor::class, ['record' => $instructor->getRouteKey()])
        ->assertOk()
        ->assertSee('Pham Minh Tri')
        ->assertSee('instructor.view@learnova.test')
        ->assertSee('Chuyên gia hệ thống phân tán')
        ->assertSee('Thống kê giảng dạy');
});

test('admin can update an instructor from filament edit page', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create([
        'name' => 'Old Instructor Name',
        'email' => 'instructor.edit@learnova.test',
    ]);

    Livewire::actingAs($admin)
        ->test(EditInstructor::class, ['record' => $instructor->getRouteKey()])
        ->fillForm([
            'name' => 'Updated Instructor Name',
            'phone' => '0987654321',
            'experience' => '8 năm giảng dạy Fullstack',
            'bio' => 'Tiểu sử mới cập nhật.',
            'status' => 'locked',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $instructor->refresh();

    expect($instructor->name)->toBe('Updated Instructor Name')
        ->and($instructor->phone)->toBe('0987654321')
        ->and($instructor->experience)->toBe('8 năm giảng dạy Fullstack')
        ->and($instructor->bio)->toBe('Tiểu sử mới cập nhật.')
        ->and($instructor->status)->toBe('locked');
    Livewire::test(EditInstructor::class, ['record' => $instructor->getRouteKey()])
        ->fillForm(['status' => 'active'])->call('save')->assertHasNoFormErrors();
    $this->assertDatabaseHas('audit_logs', ['subject_user_id' => $instructor->id, 'action' => 'instructor.unlocked']);
});

test('admin can lock and unlock an instructor account from table actions', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create([
        'status' => 'active',
    ]);

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('lock', $instructor);

    expect($instructor->fresh()->status)->toBe('locked');

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('unlock', $instructor->fresh());

    expect($instructor->fresh()->status)->toBe('active');
});

test('admin can delete an instructor without published courses', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('delete', $instructor);

    expect($instructor->fresh()->deleted_at)->not->toBeNull();
});

test('admin cannot delete an instructor who has active published courses', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    $course = Course::factory()->create([
        'instructor_id' => $instructor->id,
        'status' => 'draft',
    ]);

    $revision = CourseRevision::factory()->for($course)->create();

    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
    ])->save();

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('delete', $instructor);

    expect($instructor->fresh()->deleted_at)->toBeNull();
});

test('instructor details count a learner once across multiple courses', function (): void {
    $instructor = User::factory()->instructor()->create();
    $learner = User::factory()->create();
    foreach (Course::factory()->count(2)->for($instructor, 'instructor')->create() as $course) {
        $course->enrollments()->forceCreate(['user_id' => $learner->id, 'enrolled_at' => now()]);
    }

    Livewire::actingAs(User::factory()->admin()->create())->test(ViewInstructor::class, ['record' => $instructor->id])
        ->assertSchemaComponentStateSet('students_count', 1, 'infolist');
});

test('non-admin and locked admin cannot access instructor management routes', function (string $role, string $status) {
    $user = User::factory()->create([
        'role' => $role,
        'status' => $status,
    ]);

    $this->actingAs($user)
        ->get('/admin/instructors')
        ->assertForbidden();
})->with([
    'student' => ['student', 'active'],
    'instructor' => ['instructor', 'active'],
    'locked admin' => ['admin', 'locked'],
]);

test('view instructor shows taught courses list and redirects when instructor does not exist', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();

    $course = Course::factory()->create([
        'instructor_id' => $instructor->id,
        'title' => 'Kiến trúc Microservices với Laravel',
        'status' => 'draft',
    ]);
    $revision = CourseRevision::factory()->for($course)->create([
        'title' => 'Kiến trúc Microservices với Laravel',
    ]);
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
    ])->save();

    Livewire::actingAs($admin)
        ->test(ViewInstructor::class, ['record' => $instructor->getRouteKey()])
        ->assertOk()
        ->assertSee('Danh sách khóa học của giảng viên')
        ->assertSee('Kiến trúc Microservices với Laravel');

    $this->actingAs($admin)
        ->get('/admin/instructors/99999999')
        ->assertRedirect('/admin/instructors');
});

test('locking instructor stores optional reason in audit logs and blocks course editing until unlocked', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create([
        'status' => 'active',
    ]);

    expect($instructor->canEditCourses())->toBeTrue();

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('lock', $instructor, data: [
            'reason' => 'Nội dung khóa học chưa đạt chuẩn',
        ])
        ->assertHasNoTableActionErrors();

    $lockedInstructor = $instructor->fresh();

    expect($lockedInstructor->status)->toBe('locked')
        ->and($lockedInstructor->canEditCourses())->toBeFalse();

    $lockLog = AuditLog::query()
        ->where('subject_user_id', $instructor->id)
        ->where('action', 'instructor.locked')
        ->latest('id')
        ->first();

    expect($lockLog)->not->toBeNull()
        ->and($lockLog->reason)->toBe('Nội dung khóa học chưa đạt chuẩn');

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('unlock', $lockedInstructor)
        ->assertHasNoTableActionErrors();

    expect($instructor->fresh()->status)->toBe('active')
        ->and($instructor->fresh()->canEditCourses())->toBeTrue();
});

test('admin cannot delete an instructor whose unpublished course still has enrolled students', function () {
    $admin = User::factory()->admin()->create();
    $instructor = User::factory()->instructor()->create();
    $student = User::factory()->create();

    $course = Course::factory()->create([
        'instructor_id' => $instructor->id,
        'status' => 'unpublished',
    ]);

    DB::table('enrollments')->insert([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Livewire::actingAs($admin)
        ->test(ListInstructors::class)
        ->callTableAction('delete', $instructor);

    expect($instructor->fresh()->deleted_at)->toBeNull();
});
