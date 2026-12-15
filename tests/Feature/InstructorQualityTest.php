<?php

use App\Filament\Pages\InstructorQuality;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Models\Course;
use App\Models\Review;
use App\Models\User;
use App\Services\InstructorQualityReportMetrics;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

function addInstructorQualityReview(Course $course, int $rating, string $status = 'published'): Review
{
    $enrollment = $course->enrollments()->forceCreate([
        'user_id' => User::factory()->create()->id,
        'enrolled_at' => now(),
    ]);

    return $enrollment->review()->forceCreate([
        'rating' => $rating,
        'status' => $status,
        'deleted_at' => $status === 'deleted' ? now() : null,
    ]);
}

test('admins see instructor ratings ranked from public reviews only', function (): void {
    $admin = User::factory()->admin()->create();
    $topInstructor = User::factory()->instructor()->create(['name' => 'Top Instructor']);
    $otherInstructor = User::factory()->instructor()->create(['name' => 'Other Instructor']);
    $unratedInstructor = User::factory()->instructor()->create(['name' => 'Unrated Instructor']);

    $course = Course::factory()->for($topInstructor, 'instructor')->create();
    addInstructorQualityReview($course, 5);
    addInstructorQualityReview(Course::factory()->for($topInstructor, 'instructor')->create(), 4);
    addInstructorQualityReview($course, 1, 'hidden');
    addInstructorQualityReview($course, 1, 'deleted');
    addInstructorQualityReview(Course::factory()->for($otherInstructor, 'instructor')->create(), 3);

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

test('instructor names link to all reviews of their own courses', function (): void {
    $instructor = User::factory()->instructor()->create();
    $namesake = User::factory()->instructor()->create(['name' => $instructor->name]);
    $course = Course::factory()->for($instructor, 'instructor')->create();
    $first = addInstructorQualityReview($course, 5);
    $course->delete();
    $second = addInstructorQualityReview(Course::factory()->for($instructor, 'instructor')->create(), 2, 'hidden');
    $other = addInstructorQualityReview(Course::factory()->for($namesake, 'instructor')->create(), 4);

    $url = ReviewResource::getUrl('index', ['filters' => ['instructor' => ['value' => $instructor->id]]]);
    $this->actingAs(User::factory()->admin()->create())
        ->get(InstructorQuality::getUrl())
        ->assertSee('href="'.e($url).'"', false);

    $this->get($url)
        ->assertOk()
        ->assertSeeText($first->enrollment->learner->name)
        ->assertSeeText($second->enrollment->learner->name)
        ->assertDontSeeText($other->enrollment->learner->name);
});

test('admins see the star distribution for public reviews of the selected instructor only', function (): void {
    $instructor = User::factory()->instructor()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create();
    addInstructorQualityReview($course, 5);
    addInstructorQualityReview($course, 5);
    addInstructorQualityReview(Course::factory()->for($instructor, 'instructor')->create(), 2);
    addInstructorQualityReview($course, 1, 'hidden');
    addInstructorQualityReview($course, 2, 'deleted');
    addInstructorQualityReview(Course::factory()->create(), 3);

    $component = Livewire::actingAs(User::factory()->admin()->create())
        ->test(InstructorQuality::class)
        ->mountAction(TestAction::make('ratingDistribution')->table($instructor))
        ->assertMountedActionModalSee('Đánh giá của '.$instructor->name);

    $distribution = str(strip_tags($component->getMountedActionModalHtml()))->squish()->toString();

    expect($distribution)->toContain(
        '5 sao 2 lượt (66,7%)',
        '4 sao 0 lượt (0,0%)',
        '3 sao 0 lượt (0,0%)',
        '2 sao 1 lượt (33,3%)',
        '1 sao 0 lượt (0,0%)',
    );
});

test('the quick period scopes both instructor ratings and their star distribution', function (): void {
    $this->travelTo(now()->parse('2030-02-02 12:00:00'));
    $instructor = User::factory()->instructor()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create();
    addInstructorQualityReview($course, 1);

    $this->travel(1)->day();
    addInstructorQualityReview($course, 5);
    addInstructorQualityReview($course, 2, 'hidden');

    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->test(InstructorQuality::class)
        ->assertSeeText('3,0 / 5')
        ->callAction(TestAction::make('today')->schemaComponent('quickPeriods', schema: 'filtersForm'))
        ->assertSeeText('5,0 / 5')
        ->assertDontSeeText('3,0 / 5')
        ->mountAction(TestAction::make('ratingDistribution')->table($instructor));

    expect(str(strip_tags($page->getMountedActionModalHtml()))->squish()->toString())
        ->toContain('5 sao 1 lượt (100,0%)', '1 sao 0 lượt (0,0%)');
});

test('removing a review recalculates the instructor rating from the remaining published reviews', function (): void {
    $course = Course::factory()->create();
    addInstructorQualityReview($course, 5);
    $removed = addInstructorQualityReview($course, 1);
    $this->actingAs(User::factory()->admin()->create());
    $url = InstructorQuality::getUrl(panel: 'admin');

    $this->get($url)->assertSeeTextInOrder([$course->instructor->name, '3,0 / 5']);
    Livewire::test(ViewReview::class, ['record' => $removed->id])->callAction('delete_review');

    $this->get($url)->assertSeeTextInOrder([$course->instructor->name, '5,0 / 5'])
        ->assertDontSeeText('3,0 / 5');
});

test('admins can filter instructors by public reviews and recover from an empty search', function (): void {
    $rated = User::factory()->instructor()->create(['name' => 'Nguyễn An']);
    $unrated = User::factory()->instructor()->create(['name' => 'Trần Bình']);
    addInstructorQualityReview(Course::factory()->for($rated, 'instructor')->create(), 4);
    addInstructorQualityReview(Course::factory()->for($unrated, 'instructor')->create(), 1, 'hidden');

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(InstructorQuality::class)
        ->assertActionHidden(TestAction::make('ratingDistribution')->table($unrated))
        ->filterTable('has_reviews', true)
        ->assertCanSeeTableRecords([$rated])
        ->assertCanNotSeeTableRecords([$unrated])
        ->filterTable('has_reviews', false)
        ->assertCanSeeTableRecords([$unrated])
        ->assertCanNotSeeTableRecords([$rated])
        ->searchTable($rated->name)
        ->assertSeeText('Không tìm thấy giảng viên phù hợp')
        ->removeTableFilters()
        ->assertCanSeeTableRecords([$rated])
        ->searchTable('Tên ngoài danh sách')
        ->assertSeeText('Không tìm thấy giảng viên phù hợp');
});

test('admins can sort by review volume or lowest score with unrated instructors last by score', function (): void {
    $popular = User::factory()->instructor()->create();
    $highest = User::factory()->instructor()->create();
    $unrated = User::factory()->instructor()->create();
    $course = Course::factory()->for($popular, 'instructor')->create();
    addInstructorQualityReview($course, 2);
    addInstructorQualityReview($course, 4);
    addInstructorQualityReview(Course::factory()->for($highest, 'instructor')->create(), 5);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(InstructorQuality::class)
        ->sortTable('average_rating', 'asc')
        ->assertCanSeeTableRecords([$popular, $highest, $unrated], inOrder: true)
        ->sortTable('review_count', 'asc')
        ->assertCanSeeTableRecords([$unrated, $highest, $popular], inOrder: true);
});

test('the ranking shows a load error and recovers when the query can run again', function (): void {
    $instructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();
    $failed = false;
    DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$failed): void {
        if (! $failed && str_contains($sql, 'instructor_quality_metrics')) {
            $failed = true;

            throw new QueryException('mysql', $sql, $bindings, new RuntimeException('Ranking unavailable'));
        }
    });

    Livewire::actingAs($admin)
        ->test(InstructorQuality::class)
        ->assertSeeText('Không thể tải bảng xếp hạng')
        ->assertCanNotSeeTableRecords([$instructor])
        ->call('$refresh')
        ->assertCanSeeTableRecords([$instructor])
        ->assertDontSeeText('Không thể tải bảng xếp hạng');
});

test('the instructor quality report counts all instructors when paginating', function (): void {
    User::factory()->instructor()->count(2)->create();
    User::factory()->create();

    $instructors = app(InstructorQualityReportMetrics::class)->getInstructorQualityQuery()->paginate(1);

    expect($instructors->total())->toBe(2);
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
