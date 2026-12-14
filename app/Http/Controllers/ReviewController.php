<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function destroy(Request $request, Review $review): RedirectResponse
    {
        $course = $review->enrollment->course;
        abort_unless($course?->isPubliclyAvailable(), 404);

        $review->removeByAuthor($request->user());

        return to_route('catalog.courses.show', $course)
            ->withFragment('panel-reviews')->with('review_deleted', true);
    }
}
