<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class PublicCourseDetailService
{
    /**
     * @return array{
     *     course: Course,
     *     revision: CourseRevision,
     *     title: string,
     *     category: ?array{id: int, name: string, parent: ?array{id: int, name: string}},
     *     level: ?string,
     *     thumbnail: ?string,
     *     short_description: ?string,
     *     description: ?string,
     *     objectives: list<string>,
     *     prerequisites: list<string>,
     *     sections: list<array{
     *         title: string,
     *         lessons_count: int,
     *         duration_minutes: int,
     *         lessons: list<array{title: string, media_type: string, duration: int, has_documents: bool}>
     *     }>,
     *     totals: array{sections: int, lessons: int, duration_minutes: int, documents: int},
     *     instructor: array{
     *         name: string,
     *         bio: ?string,
     *         experience: ?string,
     *         published_courses_count: int,
     *         total_learners_count: int
     *     },
     *     active_learners_count: int,
     *     review_summary: array{
     *         average: ?float,
     *         total: int,
     *         breakdown: array<int, int>
     *     },
     *     reviews: Collection<int, Review>,
     *     viewer_review: ?Review,
     *     can_review: bool,
     *     cta_state: string,
     *     is_free: bool
     * }
     */
    public function buildPublicDetail(Course $course, ?User $viewer = null): array
    {
        abort_unless($course->isPubliclyAvailable(), 404);

        $course->load([
            'instructor:id,name,avatar,bio,experience',
            'publishedRevision:id,course_id,version_no,title,category_id,level,thumbnail,content_snapshot,created_at',
            'publishedRevision.category:id,parent_id,name,slug',
            'publishedRevision.category.parent:id,name,slug',
        ]);

        $revision = $course->publishedRevision;
        abort_if($revision === null, 404);

        $snapshot = is_array($revision->content_snapshot) ? $revision->content_snapshot : [];
        $parsedSyllabus = $this->parsePublicSyllabus($snapshot);

        $categoryModel = $revision->category;
        $category = $categoryModel !== null
            ? [
                'id' => (int) $categoryModel->id,
                'name' => $categoryModel->name,
                'parent' => $categoryModel->parent !== null
                    ? [
                        'id' => (int) $categoryModel->parent->id,
                        'name' => $categoryModel->parent->name,
                    ]
                    : null,
            ]
            : null;

        $activeLearnersCount = (int) DB::table('enrollments as e')
            ->join('enrollment_grants as eg', function ($join): void {
                $join->on('eg.enrollment_id', '=', 'e.id')
                    ->whereNull('eg.revoked_at');
            })
            ->where('e.course_id', $course->id)
            ->count();

        $reviewSummary = $this->buildReviewSummary($course);

        $viewerEnrollment = $viewer === null ? null : Enrollment::query()
            ->where('user_id', $viewer->getKey())
            ->where('course_id', $course->getKey())
            ->with(['grant:id,enrollment_id,source,revoked_at', 'review'])
            ->first();
        $viewerReview = $viewerEnrollment?->review;
        if ($viewerEnrollment !== null && $viewerReview === null) {
            $viewerReview = Review::withTrashed()
                ->where('enrollment_id', $viewerEnrollment->getKey())
                ->first();
        }
        $viewerGrant = $viewerEnrollment?->grant;
        $canReview = $viewer !== null && $viewer->isActive() && ! $viewer->trashed()
            && $viewerEnrollment?->started_at !== null && in_array($viewerGrant?->source, ['paid', 'free'], true) && $viewerGrant->revoked_at === null
            && ($viewerReview === null || ! $viewerReview->trashed());

        $reviews = Review::query()
            ->select('reviews.*')
            ->join('enrollments as e', 'e.id', '=', 'reviews.enrollment_id')
            ->where('e.course_id', $course->id)
            ->where('reviews.status', 'published')
            ->whereNull('reviews.deleted_at')
            ->with(['enrollment:id,user_id', 'enrollment.learner:id,name'])
            ->orderByDesc('reviews.created_at')
            ->orderByDesc('reviews.id')
            ->limit(20)
            ->get();

        $instructorModel = $course->instructor;
        $instructorPublishedCount = (int) Course::query()
            ->where('instructor_id', $course->instructor_id)
            ->where('status', 'published')
            ->whereNotNull('published_revision_id')
            ->whereNull('blocked_at')
            ->count();

        $instructorLearnersCount = (int) DB::table('courses as c')
            ->join('enrollments as e', 'e.course_id', '=', 'c.id')
            ->join('enrollment_grants as eg', function ($join): void {
                $join->on('eg.enrollment_id', '=', 'e.id')
                    ->whereNull('eg.revoked_at');
            })
            ->where('c.instructor_id', $course->instructor_id)
            ->where('c.status', 'published')
            ->whereNotNull('c.published_revision_id')
            ->whereNull('c.blocked_at')
            ->whereNull('c.deleted_at')
            ->count();

        $isFree = $course->isFree();

        $ctaState = $this->resolveCtaState($course, $viewer, $isFree);

        return [
            'course' => $course,
            'revision' => $revision,
            'title' => $revision->title,
            'category' => $category,
            'level' => $revision->level,
            'thumbnail' => $revision->thumbnail,
            'short_description' => $this->normalizeOptionalText($snapshot['short_description'] ?? null),
            'description' => $this->normalizeOptionalText($snapshot['description'] ?? null),
            'objectives' => $this->splitBulletLines($snapshot['objectives'] ?? null),
            'prerequisites' => $this->splitBulletLines($snapshot['prerequisites'] ?? null),
            'sections' => $parsedSyllabus['sections'],
            'totals' => $parsedSyllabus['totals'],
            'instructor' => [
                'name' => (string) ($instructorModel?->name ?? 'Giảng viên Learnova'),
                'avatar_url' => filled($instructorModel?->avatar) ? route('catalog.courses.instructor-avatar', $course) : null,
                'bio' => $this->normalizeOptionalText($instructorModel?->bio),
                'experience' => $this->normalizeOptionalText($instructorModel?->experience),
                'published_courses_count' => $instructorPublishedCount,
                'total_learners_count' => $instructorLearnersCount,
            ],
            'active_learners_count' => $activeLearnersCount,
            'review_summary' => $reviewSummary,
            'reviews' => $reviews,
            'viewer_review' => $viewerReview,
            'can_review' => $canReview,
            'cta_state' => $ctaState,
            'is_free' => $isFree,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{
     *     sections: list<array{
     *         title: string,
     *         lessons_count: int,
     *         duration_minutes: int,
     *         lessons: list<array{title: string, media_type: string, duration: int, has_documents: bool}>
     *     }>,
     *     totals: array{sections: int, lessons: int, duration_minutes: int, documents: int}
     * }
     */
    private function parsePublicSyllabus(array $snapshot): array
    {
        $rawSections = is_array($snapshot['sections'] ?? null) ? $snapshot['sections'] : [];
        $sections = [];
        $totalLessons = 0;
        $totalDuration = 0;
        $totalDocuments = 0;

        foreach ($rawSections as $rawSection) {
            if (! is_array($rawSection)) {
                continue;
            }

            $rawLessons = is_array($rawSection['lessons'] ?? null) ? $rawSection['lessons'] : [];
            $lessons = [];
            $sectionDuration = 0;

            foreach ($rawLessons as $rawLesson) {
                if (! is_array($rawLesson)) {
                    continue;
                }

                $duration = max(0, (int) ($rawLesson['duration'] ?? 0));
                $rawAssets = is_array($rawLesson['assets'] ?? null) ? $rawLesson['assets'] : [];
                $lessonDocCount = 0;

                foreach ($rawAssets as $rawAsset) {
                    if (is_array($rawAsset) && ($rawAsset['kind'] ?? null) === 'document') {
                        $lessonDocCount++;
                    }
                }

                $lessons[] = [
                    'title' => (string) ($rawLesson['title'] ?? ''),
                    'media_type' => ($rawLesson['media_type'] ?? 'text') === 'video' ? 'video' : 'text',
                    'duration' => $duration,
                    'has_documents' => $lessonDocCount > 0,
                ];

                $sectionDuration += $duration;
                $totalLessons++;
                $totalDuration += $duration;
                $totalDocuments += $lessonDocCount;
            }

            $sections[] = [
                'title' => (string) ($rawSection['title'] ?? ''),
                'lessons_count' => count($lessons),
                'duration_minutes' => $sectionDuration,
                'lessons' => $lessons,
            ];
        }

        return [
            'sections' => $sections,
            'totals' => [
                'sections' => count($sections),
                'lessons' => $totalLessons,
                'duration_minutes' => $totalDuration,
                'documents' => $totalDocuments,
            ],
        ];
    }

    /**
     * @return array{average: ?float, total: int, breakdown: array<int, int>}
     */
    private function buildReviewSummary(Course $course): array
    {
        $rows = DB::table('enrollments as e')
            ->join('reviews as r', function ($join): void {
                $join->on('r.enrollment_id', '=', 'e.id')
                    ->where('r.status', '=', 'published')
                    ->whereNull('r.deleted_at');
            })
            ->where('e.course_id', $course->id)
            ->groupBy('r.rating')
            ->select('r.rating')
            ->selectRaw('COUNT(*) as rating_count')
            ->get();

        $breakdown = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $total = 0;
        $weightedSum = 0;

        foreach ($rows as $row) {
            $star = (int) $row->rating;
            $count = (int) $row->rating_count;
            if (isset($breakdown[$star])) {
                $breakdown[$star] = $count;
                $total += $count;
                $weightedSum += $star * $count;
            }
        }

        return [
            'average' => $total > 0 ? round($weightedSum / $total, 1) : null,
            'total' => $total,
            'breakdown' => $breakdown,
        ];
    }

    private function resolveCtaState(Course $course, ?User $viewer, bool $isFree): string
    {
        $payable = $course->currency === 'VND' && VnpayGateway::supportsAmount($course->effective_price);
        if ($viewer === null) {
            return $isFree || $payable ? 'guest' : 'unavailable';
        }

        if ($viewer->status !== 'active' || $viewer->trashed()) {
            return 'account_restricted';
        }

        // Entitlement (grant) is checked independently of role per OD-11.
        $enrollment = Enrollment::query()
            ->where('user_id', $viewer->id)
            ->where('course_id', $course->id)
            ->with('grant:id,enrollment_id,revoked_at')
            ->first();

        if ($enrollment !== null && $enrollment->grant !== null) {
            return $enrollment->grant->revoked_at === null ? 'enrolled' : 'revoked';
        }

        // Self-purchase is forbidden for the course owner per OD-11.
        if ((string) $course->instructor_id === (string) $viewer->id) {
            return 'owner';
        }

        if ($isFree) {
            return $viewer->can('enrollFree', $course) ? 'can_enroll_free' : 'account_restricted';
        }

        if (! $payable) {
            return 'unavailable';
        }

        return $viewer->can('purchase', $course) ? 'can_buy' : 'account_restricted';
    }

    private function normalizeOptionalText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /** @return list<string> */
    private function splitBulletLines(mixed $value): array
    {
        $text = $this->normalizeOptionalText($value);
        if ($text === null) {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $items = [];

        foreach ($lines as $line) {
            $cleaned = trim(ltrim(trim($line), '-*•'));
            if ($cleaned !== '') {
                $items[] = $cleaned;
            }
        }

        return $items;
    }
}
