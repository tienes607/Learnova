<?php

use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['course-basic.enabled' => true]);
});

test('instructor can view the one to five star distribution for an owned course', function (): void {
    $models = modelFixture('Review')['models'];

    $models['Review']->forceFill(['rating' => 5, 'comment' => 'Đánh giá năm sao'])->saveOrFail();
    foreach ([1, 2, 3, 4] as $rating) {
        $student = User::factory()->create();
        $enrollment = Enrollment::forceCreate([
            'user_id' => $student->id,
            'course_id' => $models['Course']->id,
            'enrolled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Review::forceCreate([
            'enrollment_id' => $enrollment->id,
            'rating' => $rating,
            'comment' => 'Đánh giá '.$rating.' sao',
            'status' => 'published',
            'created_at' => now()->subDays($rating),
            'updated_at' => now()->subDays($rating),
        ]);
    }

    $this->actingAs($models['Instructor'])
        ->get(route('instructor.courses.rating', $models['Course']))
        ->assertOk()
        ->assertSee($models['Course']->title)
        ->assertSee('Rating khóa học')
        ->assertSee('1 sao')
        ->assertSee('2 sao')
        ->assertSee('3 sao')
        ->assertSee('4 sao')
        ->assertSee('5 sao')
        ->assertSee('Đánh giá năm sao')
        ->assertSee('Đánh giá 1 sao');
});

test('instructor cannot view rating details for another instructors course', function (): void {
    $models = modelFixture('Review')['models'];
    $other = modelFixture('Review')['models'];

    $this->actingAs($models['Instructor'])
        ->get(route('instructor.courses.rating', $other['Course']))
        ->assertNotFound();
});
