<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewReportRequest;
use App\Models\Review;
use App\Services\SubmitReviewReport;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;

class ReviewReportController extends Controller
{
    public function store(StoreReviewReportRequest $request, Review $review, SubmitReviewReport $submit): RedirectResponse
    {
        $redirect = redirect($request->getRedirectUrl());

        try {
            $submit->handle($review, $request->user(), $request->validated('reason'));
        } catch (QueryException $exception) {
            report($exception);

            return $redirect->withInput($request->validated())
                ->withErrors(['reason' => 'Chưa thể gửi báo cáo. Vui lòng thử lại.'], 'review-'.$review->getKey());
        }

        return $redirect->with('reported_review_id', $review->getKey());
    }
}
