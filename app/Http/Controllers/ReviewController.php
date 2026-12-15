<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCourseReviewRequest;
use App\Models\Course;
use App\Models\Review;
use App\Services\SaveCourseReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function store(SaveCourseReviewRequest $request, Course $course, SaveCourseReview $saveReview): RedirectResponse
    {
        $saveReview->create($request->user(), $course, $this->reviewData($request));

        return to_route('catalog.courses.show', $course)
            ->withFragment('panel-reviews')->with('review_saved', true);
    }

    public function update(SaveCourseReviewRequest $request, Review $review, SaveCourseReview $saveReview): RedirectResponse
    {
        $saveReview->update($request->user(), $review, $this->reviewData($request));

        return to_route('catalog.courses.show', $review->enrollment->course)
            ->withFragment('panel-reviews')->with('review_saved', true);
    }

    public function destroy(Request $request, Review $review): RedirectResponse
    {
        $course = $review->enrollment->course;
        abort_unless($course?->isPubliclyAvailable(), 404);

        $review->removeByAuthor($request->user());

        return to_route('catalog.courses.show', $course)
            ->withFragment('panel-reviews')->with('review_deleted', true);
    }

    /** @return array{rating: int, comment: ?string} */
    private function reviewData(SaveCourseReviewRequest $request): array
    {
        $validated = $request->safe()->only(['rating', 'comment']);

        return [
            'rating' => (int) $validated['rating'],
            'comment' => $validated['comment'] ?? null,
        ];
    }
}
