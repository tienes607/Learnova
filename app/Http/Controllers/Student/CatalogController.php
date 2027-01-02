<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\CourseThumbnailStorage;
use App\Services\ManageOwnAccount;
use App\Services\PublicCatalogService;
use App\Services\PublicCourseDetailService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogController extends Controller
{
    public function __construct(
        private PublicCatalogService $catalogService,
        private PublicCourseDetailService $courseDetailService,
        private CourseThumbnailStorage $thumbnails,
    ) {}

    public function home(Request $request): View
    {
        $pillCategories = new Collection;
        $selectedCategoryId = null;
        $featuredCourses = new Collection;
        $totalPublicCourses = 0;

        try {
            $categories = $this->catalogService->catalogCategories();
            $rootCategories = $categories->whereNull('parent_id')->values();
            $pillCategories = $rootCategories->isNotEmpty() ? $rootCategories->take(6) : $categories->take(6);

            $rawCategoryId = $request->query('category');
            if (is_numeric($rawCategoryId) && $categories->contains('id', (int) $rawCategoryId)) {
                $selectedCategoryId = (int) $rawCategoryId;
            }

            $featuredCourses = $this->catalogService->featuredCourses($selectedCategoryId, 4);
            $totalPublicCourses = $this->catalogService->countPublicCourses();
        } catch (QueryException|InvalidArgumentException) {
            // Gracefully render public landing shell when database is unavailable.
        }

        return view('student.home', [
            'pillCategories' => $pillCategories,
            'selectedCategoryId' => $selectedCategoryId,
            'featuredCourses' => $featuredCourses,
            'totalPublicCourses' => $totalPublicCourses,
        ]);
    }

    public function index(): View
    {
        return view('student.catalog.index');
    }

    public function show(Course $course, Request $request): View|Response|RedirectResponse
    {
        $viewer = $request->user('web');
        $confirmPurchase = $viewer !== null && $request->session()->pull('checkout.course_id') === $course->getKey();
        if (! $course->isPubliclyAvailable()) {
            if ($viewer !== null && $course->status === 'unpublished' && $course->revisions()->grantedTo($viewer)->exists()) {
                return to_route('learning.show', $course);
            }

            return response()->view('student.courses.unavailable', [], 404);
        }

        $detail = $this->courseDetailService->buildPublicDetail($course, $viewer);

        return view('student.courses.show', [
            'detail' => $detail,
            'confirmPurchase' => $confirmPurchase,
            'checkoutKey' => $detail['cta_state'] === 'can_buy' ? (string) Str::uuid() : null,
        ]);
    }

    public function thumbnail(Course $course): StreamedResponse
    {
        abort_unless($course->isPubliclyAvailable(), 404);

        $revision = $course->publishedRevision;
        $path = $revision?->thumbnail;
        abort_unless(is_string($path) && CourseThumbnailStorage::isManagedPath($path), 404);

        return $this->thumbnails->stream($path);
    }

    public function instructorAvatar(Course $course, ManageOwnAccount $accounts): StreamedResponse
    {
        abort_unless($course->isPubliclyAvailable() && $course->instructor !== null, 404);

        return $accounts->streamAvatar($course->instructor);
    }
}
