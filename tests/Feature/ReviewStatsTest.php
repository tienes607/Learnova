<?php

use App\Filament\Pages\ReviewStats;
use App\Filament\Widgets\ReviewStatsWidget;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the review report and its summary widgets', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/reports/reviews')
        ->assertSee('Thống kê đánh giá')
        ->assertSee('Tổng số đánh giá')
        ->assertSee('Điểm đánh giá trung bình');
});

test('students cannot view the review report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/reports/reviews')
        ->assertForbidden();
});

test('review report counts reviews and rounds the average rating to one decimal place', function (): void {
    foreach ([4, 5, 5] as $rating) {
        $review = modelFixture('Review')['root'];
        $review->rating = $rating;
        $review->saveOrFail();
    }

    $widget = new class extends ReviewStatsWidget
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };

    $stats = $widget->exposedStats();

    expect($stats[0]->getValue())->toBe('3')
        ->and($stats[1]->getValue())->toBe('4,7 / 5 sao');
});

test('review report displays zero and a message when no reviews exist', function (): void {
    $widget = new class extends ReviewStatsWidget
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };

    $stats = $widget->exposedStats();

    expect($stats[0]->getValue())->toBe('0')
        ->and($stats[0]->getDescription())->toBe('Chưa có dữ liệu đánh giá.');
    expect($stats[1]->getValue())->toBe('0,0 / 5 sao');

    expect((new ReviewStats)->getWidgets())->toBe([ReviewStatsWidget::class]);
});
