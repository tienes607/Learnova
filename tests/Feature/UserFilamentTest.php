<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admin can render student create page', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/students/create')
        ->assertOk()
        ->assertSee('Thông tin tài khoản')
        ->assertSee('Hồ sơ cá nhân');
});

test('non-admin and locked admin cannot access student management routes', function (string $role, string $status) {
    $user = User::factory()->create([
        'role' => $role,
        'status' => $status,
    ]);

    $this->actingAs($user)
        ->get('/admin/students')
        ->assertForbidden();
})->with([
    'student' => ['student', 'active'],
    'instructor' => ['instructor', 'active'],
    'locked admin' => ['admin', 'locked'],
]);

test('admin can list students and only see student accounts', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create([
        'name' => 'Nguyen Thi Hoc Vien',
        'email' => 'student.list@learnova.test',
        'role' => 'student',
    ]);
    $instructor = User::factory()->instructor()->create([
        'name' => 'Tran Van Giang Vien',
        'email' => 'instructor.hidden@learnova.test',
    ]);

    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$student])
        ->assertCanNotSeeTableRecords([$instructor, $admin]);
});

test('admin can expand and restore the student table while keeping the current search', function (): void {
    $student = User::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(ListUsers::class)
        ->searchTable($student->email)
        ->assertSee('Mở rộng bảng')
        ->callAction('toggleTableWidth')
        ->assertSee('Thu gọn bảng')
        ->assertSeeHtml('aria-expanded="true"')
        ->assertSet('tableSearch', $student->email)
        ->assertCanSeeTableRecords([$student])
        ->callAction('toggleTableWidth')
        ->assertSee('Mở rộng bảng')
        ->assertSeeHtml('aria-expanded="false"')
        ->assertSet('tableSearch', $student->email);
});

test('admin can search students by name or email case-insensitively and filter by status', function () {
    $admin = User::factory()->admin()->create();
    $activeStudent = User::factory()->create([
        'name' => 'Le Minh Anh',
        'email' => 'minh.anh@learnova.test',
        'status' => 'active',
    ]);
    $lockedStudent = User::factory()->locked()->create([
        'name' => 'Pham Quoc Bao',
        'email' => 'quoc.bao@learnova.test',
    ]);

    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->searchTable('MINH.ANH@LEARNOVA.TEST')
        ->assertCanSeeTableRecords([$activeStudent])
        ->assertCanNotSeeTableRecords([$lockedStudent])
        ->searchTable('')
        ->filterTable('status', 'locked')
        ->assertCanSeeTableRecords([$lockedStudent])
        ->assertCanNotSeeTableRecords([$activeStudent]);
});

test('student searches treat wildcard characters literally and reject wildcard-only input', function (): void {
    $student = User::factory()->create(['email' => 'minh_anh@learnova.test']);
    $other = User::factory()->create(['email' => 'minhxanh@learnova.test']);

    Livewire::actingAs(User::factory()->admin()->create())->test(ListUsers::class)
        ->searchTable('%')->assertCountTableRecords(0)
        ->searchTable('_')->assertCountTableRecords(0)
        ->searchTable('MINH_ANH')->assertCanSeeTableRecords([$student])->assertCanNotSeeTableRecords([$other])
        ->searchTable('minh%anh')->assertSee('Không có kết quả phù hợp.');
});

test('admin can create a student from filament create page', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateUser::class)
        ->fillForm([
            'name' => 'Nguyen Van Test',
            'email' => 'student.create.test@learnova.test',
            'password' => 'SecretPass123!',
            'role' => 'student',
            'status' => 'active',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $student = User::query()
        ->where('email', 'student.create.test@learnova.test')
        ->first();

    expect($student)->not->toBeNull()
        ->and($student->name)->toBe('Nguyen Van Test')
        ->and($student->role)->toBe('student')
        ->and($student->status)->toBe('active');
});

test('a profile update rolls back a name change and lock when the requested role is invalid', function (): void {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['remember_token' => 'existing-session-token']);

    expect(fn () => app(UserAccountGovernance::class)->updateProfile($admin, $student, [
        'name' => 'Updated profile', 'status' => 'locked', 'role' => 'unknown',
    ]))->toThrow(InvalidArgumentException::class, 'Vai trò không hợp lệ.');

    $this->assertDatabaseHas('users', [
        'id' => $student->id, 'name' => $student->name, 'status' => 'active',
        'role' => 'student', 'remember_token' => $student->remember_token,
    ]);
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $student->id, 'action' => 'user.locked']);
});

test('editing a student profile with an empty password preserves the existing login', function (): void {
    $student = User::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(EditUser::class, ['record' => $student->id])
        ->fillForm(['name' => 'Tên mới', 'password' => ''])
        ->call('save')->assertHasNoFormErrors();

    $this->assertDatabaseHas('users', ['id' => $student->id, 'name' => 'Tên mới', 'password' => $student->password]);
});

test('admin can view student details with enrollment history', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create([
        'name' => 'Tran Gia Huy',
        'email' => 'student.view@learnova.test',
    ]);
    $course = Course::factory()->create([
        'title' => 'Laravel Livewire Mastery',
    ]);

    DB::table('enrollments')->insert([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Livewire::actingAs($admin)
        ->test(ViewUser::class, ['record' => $student->getRouteKey()])
        ->assertOk()
        ->assertSee('Tran Gia Huy')
        ->assertSee('student.view@learnova.test')
        ->assertSee('Lịch sử ghi danh khóa học')
        ->assertSee('Laravel Livewire Mastery');
});

test('admin can preview student profiles and their own enrollment history from the list', function (): void {
    $student = User::factory()->create();
    $other = User::factory()->create();
    $course = Course::factory()->create(['title' => 'Thiết kế cơ sở dữ liệu']);
    $secondCourse = Course::factory()->create(['title' => 'Lập trình web']);
    $deletedCourse = Course::factory()->trashed()->create();

    foreach ([$course, $secondCourse, $deletedCourse] as $enrolledCourse) {
        DB::table('enrollments')->insert([
            'user_id' => $student->id,
            'course_id' => $enrolledCourse->id,
            'enrolled_at' => '2026-11-20 08:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(ListUsers::class)
        ->assertDontSee('Xem nhanh');
    $table = $page->instance()->getTable();
    expect($table->getRecordUrl($student))->toBeNull();

    $page->mountAction(TestAction::make($table->getRecordAction($student))->table($student))
        ->assertMountedActionModalSee([$student->email, $course->title, $secondCourse->title, '20/11/2026', 'Khóa học không còn tồn tại'])
        ->assertMountedActionModalSeeHtml([
            'href="'.route('filament.admin.resources.courses.view', $course).'"',
            'href="'.route('filament.admin.resources.courses.view', $secondCourse).'"',
        ])
        ->assertMountedActionModalDontSeeHtml('href="'.route('filament.admin.resources.courses.view', $deletedCourse).'"')
        ->call('unmountAction')
        ->mountAction(TestAction::make('quickView')->table($other))
        ->assertMountedActionModalSee([$other->email, 'Học viên chưa ghi danh khóa học nào.'])
        ->assertMountedActionModalDontSee([$course->title])
        ->assertMountedActionModalSee(['Chỉnh sửa', 'Đổi vai trò', 'Xóa tài khoản'])
        ->mountAction('delete')
        ->assertMountedActionModalSee('Xóa học viên')
        ->callMountedAction()
        ->assertHasFormErrors(['confirm_delete']);

    $this->assertNotSoftDeleted($other);
});

test('viewing a non-existent student redirects back to student list', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/students/99999999')
        ->assertRedirect('/admin/students');
});

test('admin can lock and unlock a student with audit logs and forced logout on next access', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create([
        'status' => 'active',
        'remember_token' => 'existing-remember-token',
    ]);

    DB::table('sessions')->insert([
        'id' => 'sess-student-'.uniqid(),
        'user_id' => $student->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode('test'),
        'last_activity' => time(),
    ]);

    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('lock', $student, data: [
            'reason' => 'Vi phạm nội quy bình luận',
        ])
        ->assertHasNoTableActionErrors();

    expect($student->fresh()->status)->toBe('locked')
        ->and($student->fresh()->remember_token)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $student->id)->exists())->toBeFalse();

    $lockLog = AuditLog::query()
        ->where('subject_user_id', $student->id)
        ->where('action', 'user.locked')
        ->latest('id')
        ->first();

    expect($lockLog)->not->toBeNull()
        ->and($lockLog->actor_id)->toBe($admin->id)
        ->and($lockLog->from_status)->toBe('active')
        ->and($lockLog->to_status)->toBe('locked')
        ->and($lockLog->reason)->toBe('Vi phạm nội quy bình luận');

    // Locked student is forced to log out on next web request
    $this->actingAs($student->fresh())
        ->get('/')
        ->assertRedirect('/');
    $this->assertGuest();

    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('unlock', $student->fresh())
        ->assertHasNoTableActionErrors();

    expect($student->fresh()->status)->toBe('active');

    $unlockLog = AuditLog::query()
        ->where('subject_user_id', $student->id)
        ->where('action', 'user.unlocked')
        ->latest('id')
        ->first();

    expect($unlockLog)->not->toBeNull()
        ->and($unlockLog->actor_id)->toBe($admin->id)
        ->and($unlockLog->from_status)->toBe('locked')
        ->and($unlockLog->to_status)->toBe('active');
});

test('admin can change student role and cannot change own role or keep unchanged role', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['role' => 'student']);

    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('changeRole', $student, data: [
            'role' => 'instructor',
        ])
        ->assertHasNoTableActionErrors();

    expect($student->fresh()->role)->toBe('instructor');

    $roleLog = AuditLog::query()
        ->where('subject_user_id', $student->id)
        ->where('action', 'user.role_changed')
        ->latest('id')
        ->first();

    expect($roleLog)->not->toBeNull()
        ->and($roleLog->actor_id)->toBe($admin->id);

    $governance = app(UserAccountGovernance::class);

    expect(fn () => $governance->changeRole($admin, $admin, 'student'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $governance->changeRole($admin, $student->fresh(), 'instructor'))
        ->toThrow(InvalidArgumentException::class);

    // EditUser updates student profile and role
    $anotherStudent = User::factory()->create(['role' => 'student']);

    Livewire::actingAs($admin)
        ->test(EditUser::class, ['record' => $anotherStudent->getRouteKey()])
        ->fillForm([
            'name' => 'Updated Student Name',
            'email' => $anotherStudent->email,
            'role' => 'instructor',
            'status' => 'locked',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $anotherStudent->refresh();
    expect($anotherStudent->name)->toBe('Updated Student Name')
        ->and($anotherStudent->role)->toBe('instructor')
        ->and($anotherStudent->status)->toBe('locked')
        ->and($anotherStudent->remember_token)->toBeNull();
    foreach (['user.role_changed', 'user.locked'] as $action) {
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'subject_user_id' => $anotherStudent->id, 'action' => $action]);
    }
});

test('a payment started after opening the role dialog prevents the change until resolved', function (): void {
    $this->travelTo(now()->setDate(2026, 11, 18)->setTime(0, 10));
    $fixture = modelFixture('Order')['models'];
    $student = $fixture['User'];
    $page = Livewire::actingAs(User::factory()->admin()->create())->test(ListUsers::class)
        ->mountTableAction('changeRole', $student)
        ->setTableActionData(['role' => 'instructor']);
    $payment = $fixture['Order']->payments()->forceCreate([
        'environment' => 'sandbox', 'merchant_account' => 'merchant', 'amount' => 5,
        'request_id' => 'role-test', 'provider_order_id' => 'role-test', 'status' => 'processing',
    ]);

    $page->callMountedTableAction()->assertNotified('Không thể đổi vai trò khi còn nghĩa vụ tài chính chưa xử lý. Đơn '.$fixture['Order']->order_number.' đang chờ xác minh thanh toán.');
    expect($student->refresh()->role)->toBe('student');
    $this->assertDatabaseMissing('audit_logs', ['subject_user_id' => $student->id, 'action' => 'user.role_changed']);

    $payment->forceFill(['status' => 'failed', 'verified_at' => now(), 'verification_source' => 'ipn'])->saveOrFail();
    $page->callTableAction('changeRole', $student, data: ['role' => 'instructor'])->assertNotified('Cập nhật vai trò thành công.');
    expect($student->refresh()->role)->toBe('instructor');
});

test('bulk student deletion requires explicit confirmation even for unconstrained accounts', function (): void {
    $students = User::factory()->count(2)->create();
    $admin = User::factory()->admin()->create();
    Livewire::actingAs($admin)->test(ListUsers::class)
        ->callTableBulkAction('delete', $students, ['confirm_delete' => false])
        ->assertHasTableBulkActionErrors(['confirm_delete']);

    foreach ($students as $student) {
        $this->assertNotSoftDeleted($student);
    }

    Livewire::test(ListUsers::class)
        ->callTableBulkAction('delete', $students, ['confirm_delete' => true])
        ->assertHasNoTableBulkActionErrors();
    foreach ($students as $student) {
        $this->assertSoftDeleted($student);
    }
});

test('admin must confirm two-step deletion and cannot delete students with orders or enrollments', function () {
    $admin = User::factory()->admin()->create();
    $cleanStudent = User::factory()->create();
    $enrolledStudent = User::factory()->create();
    $buyerStudent = User::factory()->create();

    $course = Course::factory()->create([
        'price' => 250000,
        'status' => 'draft',
    ]);
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
    ])->save();

    DB::table('enrollments')->insert([
        'user_id' => $enrolledStudent->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Order::factory()->forCourse($course, $buyerStudent)->create();

    // Missing second-layer confirmation fails validation
    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('delete', $cleanStudent, data: [
            'confirm_delete' => false,
        ])
        ->assertHasTableActionErrors(['confirm_delete']);

    expect($cleanStudent->fresh()->deleted_at)->toBeNull();

    // Confirmed deletion succeeds for clean student
    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('delete', $cleanStudent, data: [
            'confirm_delete' => true,
        ])
        ->assertHasNoTableActionErrors();

    expect($cleanStudent->fresh()->deleted_at)->not->toBeNull();

    // Enrolled student and buyer student cannot be deleted
    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('delete', $enrolledStudent, data: [
            'confirm_delete' => true,
        ])
        ->callTableAction('delete', $buyerStudent, data: [
            'confirm_delete' => true,
        ]);

    expect($enrolledStudent->fresh()->deleted_at)->toBeNull()
        ->and($buyerStudent->fresh()->deleted_at)->toBeNull();

    // Bulk delete also refuses deletion if any selected student has constraints
    Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableBulkAction('delete', [$buyerStudent], ['confirm_delete' => true]);

    expect($buyerStudent->fresh()->deleted_at)->toBeNull();
});
