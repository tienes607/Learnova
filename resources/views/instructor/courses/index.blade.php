@extends('layouts.instructor', [
    'title' => 'Khóa học của tôi',
    'heading' => 'Khóa học của tôi',
    'activeNav' => 'courses',
])

@php
    use App\Models\Course;
    use App\Services\CourseThumbnailStorage;

    $preservedFilterQuery = array_filter([
        'q' => $filters['q'],
        'category_id' => $filters['category_id'],
        'sort' => $filters['sort'] !== 'updated_desc' ? $filters['sort'] : null,
    ], fn (mixed $value): bool => $value !== null && $value !== '');

    $statusTabs = [
        [
            'label' => 'Tất cả',
            'count' => $summary['total'],
            'active' => $filters['status'] === null && $filters['review_status'] === null,
            'href' => route('instructor.courses.index', $preservedFilterQuery),
        ],
        [
            'label' => 'Đã xuất bản',
            'count' => $summary['published'],
            'active' => $filters['status'] === 'published' && $filters['review_status'] === null,
            'href' => route('instructor.courses.index', array_merge($preservedFilterQuery, ['status' => 'published'])),
        ],
        [
            'label' => 'Bản nháp',
            'count' => $summary['draft'],
            'active' => $filters['status'] === 'draft' && $filters['review_status'] === null,
            'href' => route('instructor.courses.index', array_merge($preservedFilterQuery, ['status' => 'draft'])),
        ],
        [
            'label' => 'Chờ duyệt',
            'count' => $summary['pending_review'],
            'active' => $filters['review_status'] === 'pending',
            'href' => route('instructor.courses.index', array_merge($preservedFilterQuery, ['review_status' => 'pending'])),
        ],
        [
            'label' => 'Bị từ chối',
            'count' => $summary['rejected'],
            'active' => $filters['review_status'] === 'rejected',
            'href' => route('instructor.courses.index', array_merge($preservedFilterQuery, ['review_status' => 'rejected'])),
        ],
    ];

    $courseMonogram = static function (string $title): string {
        $words = preg_split('/\s+/u', trim($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return 'KH';
        }

        $firstWord = rtrim($words[0], ':;,.-');

        if ($firstWord !== '' && mb_strlen($firstWord, 'UTF-8') <= 5) {
            return $firstWord;
        }

        $initials = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8');
        }

        return $initials !== '' ? $initials : 'KH';
    };
@endphp

@section('page-actions')
    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('instructor.courses.statistics') }}" class="inline-flex min-h-[46px] items-center justify-center rounded-lg border border-line bg-surface px-5 py-3 text-[13px] leading-[22px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Thống kê khóa học</a>
        <a href="{{ route('instructor.courses.create') }}" class="inline-flex min-h-[46px] items-center justify-center rounded-lg bg-brand px-5 py-3 text-[13px] leading-[22px] font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">+ Tạo khóa học</a>
    </div>
@endsection

@section('content')
    @if (session('status'))
        <p role="status" class="mb-6 rounded-xl bg-success-bg px-5 py-3.5 text-sm font-medium text-success">
            {{ session('status') }}
        </p>
    @endif

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-xl bg-danger-bg p-4 text-sm text-danger">
            <p class="font-semibold">Bộ lọc tìm kiếm không hợp lệ:</p>
            <ul class="mt-1.5 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (($revenueOverview['visible'] ?? false) === true)
        @include('instructor.courses.partials.revenue-overview', ['revenueOverview' => $revenueOverview])
    @endif

    {{-- 1. Dải trạng thái lọc nhanh (Summary Pill Strip) --}}
    <nav aria-label="Lọc theo trạng thái khóa học" class="flex flex-wrap items-center gap-3">
        @foreach ($statusTabs as $tab)
            <a
                href="{{ $tab['href'] }}"
                @if ($tab['active']) aria-current="page" @endif
                class="inline-flex min-h-[34px] items-center rounded-full px-3 py-1.5 text-xs leading-[18px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $tab['active'] ? 'bg-tint font-semibold text-brand' : 'bg-canvas font-medium text-muted hover:bg-tint/60 hover:text-ink' }}"
            >
                {{ $tab['label'] }} ({{ $tab['count'] }})
            </a>
        @endforeach
    </nav>

    {{-- 2. Thanh tìm kiếm & chọn danh mục --}}
    <form
        method="GET"
        action="{{ route('instructor.courses.index') }}"
        aria-label="Tìm kiếm và lọc khóa học"
        class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-4"
    >
        @if ($filters['status'] !== null)
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
        @endif
        @if ($filters['review_status'] !== null)
            <input type="hidden" name="review_status" value="{{ $filters['review_status'] }}">
        @endif
        @if ($filters['sort'] !== 'updated_desc')
            <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        @endif

        <div class="relative flex-1">
            <label for="filter-q" class="sr-only">Tìm kiếm theo tên khóa học</label>
            <svg
                class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-muted"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <circle cx="10" cy="10" r="6" />
                <path d="m15 15 6 6" />
            </svg>
            <input
                id="filter-q"
                type="search"
                name="q"
                value="{{ old('q', $filters['q']) }}"
                maxlength="100"
                placeholder="Tìm kiếm theo tên khóa học…"
                class="block min-h-11 w-full rounded-xl border border-line bg-surface py-2.5 pr-4 pl-11 text-[13px] leading-5 text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
            >
        </div>

        <div class="relative sm:w-72 sm:shrink-0 lg:w-[350px]">
            <label for="filter-category" class="sr-only">Danh mục khóa học</label>
            <select
                id="filter-category"
                name="category_id"
                onchange="this.form.requestSubmit()"
                class="block min-h-[46px] w-full cursor-pointer appearance-none rounded-lg border border-line bg-surface px-4 py-2.5 pr-10 text-center text-[13px] leading-[22px] font-semibold text-ink transition-colors hover:bg-canvas focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
            >
                <option value="">Tất cả danh mục</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($filters['category_id'] === $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
            <svg
                class="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-muted"
                viewBox="0 0 20 20"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="m6 8 4 4 4-4" />
            </svg>
            <button type="submit" class="sr-only">Lọc</button>
        </div>
    </form>

    {{-- 3. Danh sách khóa học hoặc trạng thái rỗng --}}
    @if ($courses->isEmpty())
        <section class="mt-6 flex flex-col items-center justify-center rounded-panel border border-line bg-surface px-6 py-20 text-center">
            @if ($summary['total'] === 0)
                <svg
                    class="size-12 text-brand"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.75"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 5C8 2 4 3 2 4v15c3-1 7-1 10 1 3-2 7-2 10-1V4c-2-1-6-2-10 1Zm0 0v15" />
                </svg>
                <h2 class="mt-6 font-heading text-[22px] leading-8 font-bold text-ink">Chưa có khóa học nào</h2>
                <p class="mt-3 max-w-md text-sm leading-[22px] text-muted">
                    Bắt đầu chia sẻ kiến thức bằng khóa học đầu tiên của bạn.
                </p>
                <a
                    href="{{ route('instructor.courses.create') }}"
                    class="mt-6 inline-flex min-h-[46px] min-w-60 items-center justify-center rounded-lg bg-brand px-6 text-[13px] leading-[22px] font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Tạo khóa học
                </a>
            @else
                <svg
                    class="size-12 text-muted"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <circle cx="10" cy="10" r="6" />
                    <path d="m15 15 6 6" />
                </svg>
                <h2 class="mt-6 font-heading text-[22px] leading-8 font-bold text-ink">Không tìm thấy khóa học phù hợp</h2>
                <p class="mt-3 max-w-md text-sm leading-[22px] text-muted">
                    Thử thay đổi từ khóa hoặc xóa bộ lọc hiện tại để xem lại toàn bộ khóa học của bạn.
                </p>
                <a
                    href="{{ route('instructor.courses.index') }}"
                    class="mt-6 inline-flex min-h-[46px] items-center justify-center rounded-lg border border-line bg-surface px-6 text-[13px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Xóa bộ lọc
                </a>
            @endif
        </section>
    @else
        {{-- Giao diện bảng cho màn hình từ md trở lên --}}
        <section aria-label="Danh sách khóa học" class="mt-6 hidden overflow-hidden rounded-panel border border-line bg-surface md:block">
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[760px] border-collapse text-left">
                    <thead class="border-b border-line bg-canvas text-xs leading-5 font-semibold tracking-wide text-muted uppercase">
                        <tr>
                            <th scope="col" class="px-[18px] py-[18px]">Khóa học</th>
                            <th scope="col" class="px-4 py-[18px]">Trạng thái</th>
                            <th scope="col" class="px-4 py-[18px] text-right">Học viên</th>
                            <th scope="col" class="px-4 py-[18px] text-right">Giá bán</th>
                            <th scope="col" class="px-[18px] py-[18px] text-right">
                                <span class="sr-only">Thao tác</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($courses as $course)
                            @php
                                $hasManagedThumbnail = is_string($course->thumbnail) && CourseThumbnailStorage::isManagedPath($course->thumbnail);
                            @endphp
                            <tr class="transition-colors hover:bg-canvas/50">
                                <td class="px-[18px] py-[18px]">
                                    <div class="flex items-center gap-3.5">
                                        @if ($hasManagedThumbnail)
                                            <img
                                                src="{{ route('instructor.courses.thumbnail', $course) }}"
                                                alt="Ảnh đại diện {{ $course->title }}"
                                                class="h-[46px] w-16 shrink-0 rounded-lg border border-line/70 object-cover"
                                            >
                                        @else
                                            <div
                                                class="flex h-[46px] w-16 shrink-0 items-center justify-center rounded-lg bg-tint px-1.5 text-[13px] leading-[22px] font-semibold text-brand select-none"
                                                aria-hidden="true"
                                            >
                                                {{ $courseMonogram($course->title) }}
                                            </div>
                                        @endif

                                        <div class="min-w-0">
                                            <p class="truncate text-[13px] leading-[22px] font-semibold text-ink" title="{{ $course->title }}">
                                                {{ $course->title }}
                                            </p>
                                            <p class="mt-0.5 text-[11px] leading-[18px] text-muted">
                                                {{ $course->category?->name ?? 'Chưa phân loại' }} · {{ $course->active_lessons_count }} bài học
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-[18px] align-middle">
                                    <x-course.status-badge :course="$course" />
                                </td>

                                <td class="px-4 py-[18px] text-right align-middle text-[13px] leading-[22px] text-ink tabular-nums">
                                    {{ $course->active_enrollments_count }}
                                </td>

                                <td class="px-4 py-[18px] text-right align-middle whitespace-nowrap text-[13px] leading-[22px] text-ink tabular-nums">
                                    @if ($course->sale_price !== null)
                                        <p>{{ Course::formatVnd($course->sale_price) }}</p>
                                        <p class="text-[11px] leading-[18px] text-muted line-through">{{ Course::formatVnd($course->price) }}</p>
                                    @else
                                        <p>{{ Course::formatVnd($course->price) }}</p>
                                    @endif
                                </td>

                                <td class="px-[18px] py-[18px] text-right align-middle whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-3">
                                        @can('updateAsInstructor', $course)
                                            <a
                                                href="{{ route('instructor.courses.edit', $course) }}"
                                                class="inline-flex min-h-[46px] min-w-[98px] items-center justify-center rounded-lg border border-line bg-surface px-4 text-[13px] leading-[22px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                            >
                                                Quản lý
                                            </a>
                                        @elseif (auth('web')->user()?->can('viewPublicationAsInstructor', $course))
                                            <a
                                                href="{{ route('instructor.courses.publication', $course) }}"
                                                class="inline-flex min-h-[46px] min-w-[98px] items-center justify-center rounded-lg border border-line bg-surface px-4 text-[13px] leading-[22px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                            >
                                                Xuất bản
                                            </a>
                                        @else
                                            <button
                                                type="button"
                                                disabled
                                                aria-disabled="true"
                                                title="Khóa học chưa thể chỉnh sửa trong trạng thái hiện tại."
                                                class="inline-flex min-h-[46px] min-w-[98px] cursor-not-allowed items-center justify-center rounded-lg bg-canvas px-4 text-[13px] leading-[22px] font-medium text-muted"
                                            >
                                                Quản lý
                                            </button>
                                        @endcan

                                        <button
                                            type="button"
                                            disabled
                                            aria-disabled="true"
                                            title="Tính năng xóa khóa học sẽ được mở ở bước tiếp theo."
                                            class="inline-flex min-h-[46px] min-w-[70px] cursor-not-allowed items-center justify-center rounded-lg bg-canvas px-4 text-[13px] leading-[22px] font-medium text-muted"
                                        >
                                            Xóa
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Giao diện thẻ dọc cho màn hình nhỏ (< md) --}}
        <section aria-label="Danh sách khóa học trên di động" class="mt-6 flex flex-col gap-4 md:hidden">
            @foreach ($courses as $course)
                @php
                    $hasManagedThumbnail = is_string($course->thumbnail) && CourseThumbnailStorage::isManagedPath($course->thumbnail);
                @endphp
                <article class="rounded-panel border border-line bg-surface p-4">
                    <div class="flex items-start gap-3">
                        @if ($hasManagedThumbnail)
                            <img
                                src="{{ route('instructor.courses.thumbnail', $course) }}"
                                alt="Ảnh đại diện {{ $course->title }}"
                                class="h-[46px] w-16 shrink-0 rounded-lg border border-line/70 object-cover"
                            >
                        @else
                            <div
                                class="flex h-[46px] w-16 shrink-0 items-center justify-center rounded-lg bg-tint px-1.5 text-[13px] leading-[22px] font-semibold text-brand select-none"
                                aria-hidden="true"
                            >
                                {{ $courseMonogram($course->title) }}
                            </div>
                        @endif

                        <div class="min-w-0 flex-1">
                            <h2 class="text-[13px] leading-[22px] font-semibold text-ink">{{ $course->title }}</h2>
                            <p class="mt-0.5 text-[11px] leading-[18px] text-muted">
                                {{ $course->category?->name ?? 'Chưa phân loại' }} · {{ $course->active_lessons_count }} bài học
                            </p>
                        </div>
                    </div>

                    <x-course.status-badge :course="$course" class="mt-3" />

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
                        <div class="text-[13px] text-ink tabular-nums">
                            <span class="font-semibold">{{ Course::formatVnd($course->sale_price ?? $course->price) }}</span>
                            @if ($course->sale_price !== null)
                                <span class="ml-1 text-[11px] text-muted line-through">{{ Course::formatVnd($course->price) }}</span>
                            @endif
                            <p class="mt-0.5 text-[11px] text-muted">{{ $course->active_enrollments_count }} học viên</p>
                        </div>

                        <div class="flex items-center gap-2">
                            @can('updateAsInstructor', $course)
                                <a
                                    href="{{ route('instructor.courses.edit', $course) }}"
                                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 text-[13px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                >
                                    Quản lý
                                </a>
                            @elseif (auth('web')->user()?->can('viewPublicationAsInstructor', $course))
                                <a
                                    href="{{ route('instructor.courses.publication', $course) }}"
                                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 text-[13px] font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                >
                                    Xuất bản
                                </a>
                            @else
                                <button
                                    type="button"
                                    disabled
                                    aria-disabled="true"
                                    class="inline-flex min-h-11 cursor-not-allowed items-center justify-center rounded-lg bg-canvas px-4 text-[13px] font-medium text-muted"
                                >
                                    Quản lý
                                </button>
                            @endcan
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        {{-- 4. Phân trang --}}
        @if ($courses->hasPages())
            <div class="mt-6">
                {{ $courses->links() }}
            </div>
        @endif

        {{-- 5. Thanh thông báo quy tắc quản lý khóa học --}}
        <p class="mt-6 rounded-[10px] bg-tint px-4 py-4 text-xs leading-5 text-brand">
            Không thể xóa khóa đã có học viên hoặc đang chờ duyệt. Khóa đã công khai có thể được gỡ xuất bản.
        </p>
    @endif
@endsection
