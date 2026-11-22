<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('authenticated users see Learnova dashboard totals', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create(['role' => 'student']);

    $categoryId = DB::table('categories')->insertGetId([
        'name' => 'Development',
        'slug' => 'development',
    ]);

    $courseId = DB::table('courses')->insertGetId([
        'instructor_id' => $admin->id,
        'category_id' => $categoryId,
        'title' => 'Laravel Basics',
        'slug' => 'laravel-basics',
        'level' => 'beginner',
        'price' => 49.99,
        'currency' => 'USD',
        'status' => 'published',
    ]);

    DB::table('enrollments')->insert([
        'user_id' => $student->id,
        'course_id' => $courseId,
        'enrolled_at' => now(),
    ]);

    DB::table('orders')->insert([
        'user_id' => $student->id,
        'course_id' => $courseId,
        'instructor_id' => $admin->id,
        'order_number' => 'ORDER-1',
        'course_title' => 'Laravel Basics',
        'list_price' => 49.99,
        'discount_amount' => 0,
        'amount' => 49.99,
        'currency' => 'USD',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Learnova');
});

test('students cannot access the admin dashboard', function () {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin')
        ->assertForbidden();
});
