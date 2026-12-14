<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class InstructorCourseListService
{
    public const PER_PAGE = 10;

    /**
     * @param  array{q: ?string, status: ?string, review_status: ?string, category_id: ?int, sort: string}  $filters
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginate(User $instructor, array $filters): LengthAwarePaginator
    {
        $query = Course::query()
            ->where('instructor_id', $instructor->id)
            ->with([
                'category:id,name',
                'latestSubmission:course_submissions.id,course_submissions.course_id,course_submissions.status,course_submissions.reason,course_submissions.submitted_at',
                'pendingSubmission:course_submissions.id,course_submissions.course_id',
            ])
            ->withCount([
                'revisions',
                'lessons as active_lessons_count' => function (Builder $lessonQuery): void {
                    $lessonQuery
                        ->whereNull('archived_at')
                        ->whereHas('section', function (Builder $sectionQuery): void {
                            $sectionQuery->whereNull('archived_at');
                        });
                },
                'enrollments as active_enrollments_count' => function (Builder $enrollmentQuery): void {
                    $enrollmentQuery->whereHas('grant', function (Builder $grantQuery): void {
                        $grantQuery->whereNull('revoked_at');
                    });
                },
            ]);

        if ($filters['q'] !== null) {
            $escaped = $this->escapeLike($filters['q']);
            $query->where('title', 'like', '%'.$escaped.'%');
        }

        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        if ($filters['review_status'] === 'pending') {
            $query->whereHas('submissions', function (Builder $submissionQuery): void {
                $submissionQuery->where('status', 'pending');
            });
        } elseif ($filters['review_status'] === 'rejected') {
            $query->whereRaw(
                '(SELECT cs.status FROM course_submissions cs WHERE cs.course_id = courses.id ORDER BY cs.id DESC LIMIT 1) = ?',
                ['rejected']
            );
        }

        if ($filters['category_id'] !== null) {
            $query->where('category_id', $filters['category_id']);
        }

        match ($filters['sort']) {
            'created_desc' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'title_asc' => $query->orderBy('title')->orderBy('id'),
            'price_asc' => $query->orderByRaw('COALESCE(sale_price, price) ASC')->orderBy('id'),
            'price_desc' => $query->orderByRaw('COALESCE(sale_price, price) DESC')->orderByDesc('id'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
        };

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * @return array{total: int, published: int, draft: int, pending_review: int, rejected: int}
     */
    public function summary(User $instructor): array
    {
        $row = Course::query()
            ->where('instructor_id', $instructor->id)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published")
            ->selectRaw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft")
            ->selectRaw(
                "SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM course_submissions cs
                    WHERE cs.course_id = courses.id AND cs.status = 'pending'
                ) THEN 1 ELSE 0 END) as pending_review"
            )
            ->selectRaw(
                "SUM(CASE WHEN (
                    SELECT cs.status FROM course_submissions cs
                    WHERE cs.course_id = courses.id
                    ORDER BY cs.id DESC
                    LIMIT 1
                ) = 'rejected' THEN 1 ELSE 0 END) as rejected"
            )
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'published' => (int) ($row?->published ?? 0),
            'draft' => (int) ($row?->draft ?? 0),
            'pending_review' => (int) ($row?->pending_review ?? 0),
            'rejected' => (int) ($row?->rejected ?? 0),
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
