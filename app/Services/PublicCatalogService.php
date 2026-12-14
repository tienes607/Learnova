<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Course;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class PublicCatalogService
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const PRICE_FILTERS = ['all', 'free', 'under_500k', '500k_1500k', 'above_1500k'];

    public const RATING_FILTERS = ['', '4.5', '4'];

    public const SORTS = ['popular', 'newest', 'rating_desc', 'price_asc', 'price_desc'];

    public const PER_PAGE = 6;

    /**
     * @return Collection<int, Category>
     */
    public function catalogCategories(): Collection
    {
        return Category::query()
            ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug']);
    }

    /**
     * @return Collection<int, Course>
     */
    public function featuredCourses(?int $categoryId = null, int $limit = 4): Collection
    {
        $query = $this->basePublicQuery();

        if ($categoryId !== null) {
            $expandedIds = $this->expandCategoryDescendants([$categoryId]);
            if ($expandedIds === []) {
                return new Collection;
            }
            $query->whereIn('pr.category_id', $expandedIds);
        }

        $courses = $query
            ->orderByDesc(DB::raw('COALESCE(learner_stats.active_learners_count, 0)'))
            ->orderByDesc('courses.published_at')
            ->orderByDesc('courses.id')
            ->limit($limit)
            ->get();

        return $courses->each(fn (Course $course): Course => $this->hydratePublicMetadata($course));
    }

    /**
     * @param  array{
     *     q: ?string,
     *     categories: list<int>,
     *     levels: list<string>,
     *     price: string,
     *     min_rating: ?float,
     *     sort: string
     * }  $filters
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginateCatalog(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $query = $this->basePublicQuery();

        if ($filters['q'] !== null && $filters['q'] !== '') {
            $escaped = $this->escapeLike($filters['q']);
            $query->where('pr.title', 'like', '%'.$escaped.'%');
        }

        if ($filters['categories'] !== []) {
            $expandedIds = $this->expandCategoryDescendants($filters['categories']);
            if ($expandedIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('pr.category_id', $expandedIds);
            }
        }

        if ($filters['levels'] !== []) {
            $query->whereIn('pr.level', $filters['levels']);
        }

        match ($filters['price']) {
            'free' => $query->whereRaw('COALESCE(courses.sale_price, courses.price) = 0'),
            'under_500k' => $query->whereRaw('COALESCE(courses.sale_price, courses.price) < 500000'),
            '500k_1500k' => $query->whereRaw('COALESCE(courses.sale_price, courses.price) BETWEEN 500000 AND 1500000'),
            'above_1500k' => $query->whereRaw('COALESCE(courses.sale_price, courses.price) > 1500000'),
            default => null,
        };

        if ($filters['min_rating'] !== null) {
            $query->whereNotNull('review_stats.average_rating')
                ->where('review_stats.average_rating', '>=', $filters['min_rating']);
        }

        match ($filters['sort']) {
            'newest' => $query->orderByDesc('courses.published_at')->orderByDesc('courses.id'),
            'rating_desc' => $query
                ->orderByRaw('COALESCE(review_stats.average_rating, 0) DESC')
                ->orderByDesc(DB::raw('COALESCE(review_stats.published_reviews_count, 0)'))
                ->orderByDesc('courses.id'),
            'price_asc' => $query->orderByRaw('COALESCE(courses.sale_price, courses.price) ASC')->orderBy('courses.id'),
            'price_desc' => $query->orderByRaw('COALESCE(courses.sale_price, courses.price) DESC')->orderByDesc('courses.id'),
            default => $query
                ->orderByDesc(DB::raw('COALESCE(learner_stats.active_learners_count, 0)'))
                ->orderByDesc('courses.published_at')
                ->orderByDesc('courses.id'),
        };

        $paginator = $query->paginate($perPage)->withQueryString();
        $paginator->getCollection()->each(fn (Course $course): Course => $this->hydratePublicMetadata($course));

        return $paginator;
    }

    public function countPublicCourses(): int
    {
        return Course::query()
            ->join('course_revisions as pr', function ($join): void {
                $join->on('pr.id', '=', 'courses.published_revision_id')
                    ->on('pr.course_id', '=', 'courses.id');
            })
            ->where('courses.status', 'published')
            ->whereNotNull('courses.published_revision_id')
            ->whereNull('courses.blocked_at')
            ->count();
    }

    /**
     * @param  list<int>  $selectedIds
     * @return list<int>
     */
    public function expandCategoryDescendants(array $selectedIds): array
    {
        if ($selectedIds === []) {
            return [];
        }

        $allCategories = Category::query()->get(['id', 'parent_id']);
        $childrenByParent = [];
        $validIdSet = [];

        foreach ($allCategories as $category) {
            $id = (int) $category->id;
            $validIdSet[$id] = true;
            if ($category->parent_id !== null) {
                $childrenByParent[(int) $category->parent_id][] = $id;
            }
        }

        $visited = [];
        $queue = [];

        foreach ($selectedIds as $id) {
            if (isset($validIdSet[$id]) && ! isset($visited[$id])) {
                $visited[$id] = true;
                $queue[] = $id;
            }
        }

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $queue[] = $childId;
                }
            }
        }

        return array_map('intval', array_keys($visited));
    }

    /**
     * @return Builder<Course>
     */
    private function basePublicQuery(): Builder
    {
        $reviewStatsSubquery = DB::table('enrollments as e')
            ->join('reviews as r', function ($join): void {
                $join->on('r.enrollment_id', '=', 'e.id')
                    ->where('r.status', '=', 'published')
                    ->whereNull('r.deleted_at');
            })
            ->select('e.course_id')
            ->selectRaw('COUNT(r.id) as published_reviews_count')
            ->selectRaw('AVG(r.rating) as average_rating')
            ->groupBy('e.course_id');

        $learnerStatsSubquery = DB::table('enrollments as e')
            ->join('enrollment_grants as eg', function ($join): void {
                $join->on('eg.enrollment_id', '=', 'e.id')
                    ->whereNull('eg.revoked_at');
            })
            ->select('e.course_id')
            ->selectRaw('COUNT(eg.id) as active_learners_count')
            ->groupBy('e.course_id');

        return Course::query()
            ->select('courses.*')
            ->selectRaw('COALESCE(review_stats.published_reviews_count, 0) as published_reviews_count')
            ->selectRaw('review_stats.average_rating as average_rating')
            ->selectRaw('COALESCE(learner_stats.active_learners_count, 0) as active_learners_count')
            ->join('course_revisions as pr', function ($join): void {
                $join->on('pr.id', '=', 'courses.published_revision_id')
                    ->on('pr.course_id', '=', 'courses.id');
            })
            ->leftJoinSub($reviewStatsSubquery, 'review_stats', function ($join): void {
                $join->on('review_stats.course_id', '=', 'courses.id');
            })
            ->leftJoinSub($learnerStatsSubquery, 'learner_stats', function ($join): void {
                $join->on('learner_stats.course_id', '=', 'courses.id');
            })
            ->where('courses.status', 'published')
            ->whereNotNull('courses.published_revision_id')
            ->whereNull('courses.blocked_at')
            ->with([
                'instructor:id,name',
                'publishedRevision:id,course_id,title,category_id,level,thumbnail,content_snapshot',
                'publishedRevision.category:id,name,parent_id',
            ]);
    }

    private function hydratePublicMetadata(Course $course): Course
    {
        $revision = $course->publishedRevision;
        $snapshot = is_array($revision?->content_snapshot) ? $revision->content_snapshot : [];
        $sections = is_array($snapshot['sections'] ?? null) ? $snapshot['sections'] : [];

        $lessonsCount = 0;
        $totalDurationMinutes = 0;

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $lessons = is_array($section['lessons'] ?? null) ? $section['lessons'] : [];
            foreach ($lessons as $lesson) {
                if (! is_array($lesson)) {
                    continue;
                }
                $lessonsCount++;
                $totalDurationMinutes += max(0, (int) ($lesson['duration'] ?? 0));
            }
        }

        $course->setAttribute('public_title', (string) ($revision?->title ?? $course->title));
        $course->setAttribute('public_category_name', (string) ($revision?->category?->name ?? 'Chưa phân loại'));
        $course->setAttribute('public_level', $revision?->level);
        $course->setAttribute('public_thumbnail', $revision?->thumbnail);
        $course->setAttribute('public_lessons_count', $lessonsCount);
        $course->setAttribute('public_duration_minutes', $totalDurationMinutes);
        $course->setAttribute('published_reviews_count', (int) $course->getAttribute('published_reviews_count'));

        $rawAvg = $course->getAttribute('average_rating');
        $course->setAttribute('average_rating', $rawAvg !== null ? round((float) $rawAvg, 1) : null);

        return $course;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
