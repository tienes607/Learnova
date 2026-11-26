<?php

use App\Filament\Widgets\RecentOrdersWidget;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('recent orders widget renders buyer name and email via buyer relationship', function () {
    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create([
        'name' => 'Nguyen Van Hoc Vien',
        'email' => 'hocvien@learnova.test',
    ]);

    $course = Course::factory()->create([
        'status' => 'draft',
        'price' => 499000,
    ]);

    $revision = CourseRevision::factory()->for($course)->create([
        'title' => 'Laravel Testing Mastery',
    ]);

    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
    ])->save();

    $order = Order::factory()->forCourse($course->fresh(), $buyer)->create();

    Livewire::actingAs($admin)
        ->test(RecentOrdersWidget::class)
        ->assertOk()
        ->assertSee($order->order_number)
        ->assertSee('Nguyen Van Hoc Vien')
        ->assertSee('hocvien@learnova.test');
});
