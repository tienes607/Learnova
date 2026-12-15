<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['course-basic.enabled' => true]);
});

test('instructor review page lists only published reviews from the signed-in instructors courses', function (): void {
    $models = modelFixture('Review')['models'];
    $other = modelFixture('Review')['models'];
    $models['Review']->update(['comment' => 'Nhận xét thuộc khóa học của tôi']);
    $other['Review']->update(['comment' => 'Nhận xét của giảng viên khác']);

    $this->actingAs($models['Instructor'])
        ->get(route('instructor.reviews.index'))
        ->assertOk()
        ->assertSee($models['User']->name)
        ->assertSee($models['Course']->title)
        ->assertSee('Nhận xét thuộc khóa học của tôi')
        ->assertSee('5/5')
        ->assertSee(Carbon::parse($models['Review']->created_at)->format('d/m/Y H:i'))
        ->assertDontSee('Nhận xét của giảng viên khác');
});

test('students cannot access the instructor review page', function (): void {
    $student = User::factory()->create();

    $this->actingAs($student)
        ->get(route('instructor.reviews.index'))
        ->assertForbidden();
});
