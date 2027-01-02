<?php

use App\Models\User;
use App\Notifications\DecisionNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

test('only the recipient can see and acknowledge a decision in the inbox', function (): void {
    $this->withoutVite();
    $recipient = User::factory()->create();
    $other = User::factory()->create();
    $recipient->notifyNow(new DecisionNotification('Kết quả báo cáo', 'Đã gỡ đánh giá.'), ['database']);
    $other->notifyNow(new DecisionNotification('Lệnh chi trả', 'Nội dung riêng.'), ['database']);
    $notice = $recipient->notifications()->sole();
    $private = $other->notifications()->sole();
    $url = route('notifications.index');

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs($recipient)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeText('Đã gỡ đánh giá.')->assertSeeText('Chưa đọc')->assertDontSeeText('Nội dung riêng.');
    $this->patch(route('notifications.read', $private->id))->assertNotFound();
    $this->from($url)->patch(route('notifications.read', $notice->id))->assertRedirect($url);
    expect($notice->fresh()->read())->toBeTrue()->and($private->fresh()->unread())->toBeTrue();
    $this->get($url)->assertSeeText('Kết quả báo cáo')->assertDontSeeText('Đánh dấu đã đọc');
});

test('the instructor header opens the inbox and an empty inbox is readable', function (): void {
    $this->withoutVite();
    config(['course-basic.enabled' => true]);
    $this->actingAs(User::factory()->instructor()->create());
    $this->get(route('instructor.dashboard'))->assertOk()->assertSee(route('notifications.index'));
    $this->get(route('notifications.index'))->assertOk()->assertSeeText('Bạn chưa có thông báo nào.');
});
