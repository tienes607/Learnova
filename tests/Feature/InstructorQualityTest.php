<?php

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

test('admins see instructor ratings ranked from public reviews only', function (): void {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();
    $topInstructor = User::factory()->instructor()->create(['name' => 'Top Instructor']);
    $otherInstructor = User::factory()->instructor()->create(['name' => 'Other Instructor']);
    $unratedInstructor = User::factory()->instructor()->create(['name' => 'Unrated Instructor']);

    $createReview = function (User $instructor, int $rating, string $status = 'published') use ($learner): void {
        $course = Course::factory()->create(['instructor_id' => $instructor->id]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'enrolled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('reviews')->insert([
            'enrollment_id' => $enrollmentId,
            'rating' => $rating,
            'status' => $status,
            'deleted_at' => $status === 'deleted' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $createReview($topInstructor, 5);
    $createReview($topInstructor, 4);
    $createReview($topInstructor, 1, 'hidden');
    $createReview($topInstructor, 1, 'deleted');
    $createReview($otherInstructor, 3);

    $this->actingAs($admin)
        ->get('/admin/reports/instructor-quality')
        ->assertSee('Bảng xếp hạng chất lượng giảng viên')
        ->assertSeeInOrder([
            'Top Instructor',
            '4,5 / 5',
            '2',
            'Other Instructor',
            '3,0 / 5',
            '1',
            'Unrated Instructor',
            'Chưa có đánh giá',
            '0',
        ]);
});

test('guests are redirected to the admin login from the instructor quality report', function (): void {
    $this->get('/admin/reports/instructor-quality')
        ->assertRedirect(route('filament.admin.auth.login'));
});

test('non-admin users cannot view the instructor quality report', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get('/admin/reports/instructor-quality')
        ->assertForbidden();
})->with([
    'student' => ['student'],
    'instructor' => ['instructor'],
]);

test('the instructor quality report escapes instructor names', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->instructor()->create(['name' => '<script>alert(1)</script>']);

    $this->actingAs($admin)
        ->get('/admin/reports/instructor-quality')
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('the instructor quality report shows an empty state when no instructors exist', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/reports/instructor-quality')
        ->assertSee('Chưa có giảng viên')
        ->assertSee('Báo cáo sẽ hiển thị khi hệ thống có giảng viên.');
});
