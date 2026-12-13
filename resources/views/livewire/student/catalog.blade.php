@php
    $levelLabels = [
        'beginner' => 'Người mới bắt đầu',
        'intermediate' => 'Trung cấp',
        'advanced' => 'Nâng cao',
    ];

    $priceLabels = [
        'all' => 'Tất cả mức giá',
        'free' => 'Miễn phí',
        'under_500k' => 'Dưới 500.000 ₫',
        '500k_1500k' => '500.000 – 1.500.000 ₫',
        'above_1500k' => 'Trên 1.500.000 ₫',
    ];

    $ratingLabels = [
        '4.5' => 'Từ 4.5 sao trở lên',
        '4' => 'Từ 4.0 sao trở lên',
    ];

    $rootCategories = $allCategories->whereNull('parent_id')->values();
    $childrenByParent = $allCategories->whereNotNull('parent_id')->groupBy('parent_id');
@endphp

<div>
    {{-- Header tìm kiếm Catalog (Figma student-02-kham-pha) --}}
    <section class="border-b border-line bg-surface">
        <div class="mx-auto w-full max-w-[1280px] px-4 py-10 sm:px-6 lg:px-8 lg:py-12">
            <nav aria-label="Đường dẫn" class="text-xs text-muted">
                <a href="{{ route('home') }}" class="hover:text-ink">Trang chủ</a>
                <span class="mx-1.5" aria-hidden="true">/</span>
                <span class="text-ink">Khám phá khóa học</span>
            </nav>

            <h1 class="mt-4 font-heading text-3xl leading-tight font-bold tracking-tight text-ink sm:text-[40px] sm:leading-[50px]">
                Kỹ năng mới. Cơ hội mới.
            </h1>
            <p class="mt-2.5 text-sm leading-6 text-muted sm:text-base">
                Tìm khóa học phù hợp với mục tiêu, trình độ và thời gian của bạn.
            </p>

            <div class="relative mt-6 max-w-2xl">
                <label for="catalog-search-input" class="sr-only">Tìm kiếm theo tiêu đề khóa học</label>
                <svg
                    class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted"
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
                    id="catalog-search-input"
                    type="search"
                    wire:model.live.debounce.300ms="q"
                    maxlength="100"
                    placeholder="Bạn muốn học điều gì hôm nay?"
                    class="input min-h-[48px] w-full rounded-xl border border-line bg-surface pr-4 pl-12 text-sm text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                >
            </div>
        </div>
    </section>

    {{-- Nội dung chính: Sidebar bộ lọc + Lưới khóa học --}}
    <section class="bg-canvas py-8 lg:py-10">
        <div class="mx-auto grid w-full max-w-[1280px] gap-7 px-4 sm:px-6 lg:grid-cols-[260px_minmax(0,1fr)] lg:px-8">
            {{-- Sidebar Bộ lọc Desktop --}}
            <aside aria-label="Bộ lọc khóa học" class="hidden self-start rounded-2xl border border-line bg-surface p-5 lg:block">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-heading text-lg font-bold text-ink">Bộ lọc</h2>
                    @if ($hasAnyFilter)
                        <button
                            type="button"
                            wire:click="clearAllFilters"
                            class="text-xs font-semibold text-brand hover:text-brand-hover"
                        >
                            Xóa bộ lọc
                        </button>
                    @endif
                </div>

                {{-- Chủ đề (Danh mục phân cấp) --}}
                <fieldset class="mt-5 border-t border-line pt-5">
                    <legend class="text-xs font-semibold text-ink">Chủ đề</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        @foreach ($rootCategories as $category)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input
                                    type="checkbox"
                                    value="{{ $category->id }}"
                                    wire:model.live="categories"
                                    class="checkbox checkbox-primary checkbox-sm rounded"
                                >
                                <span class="leading-5">{{ $category->name }}</span>
                            </label>
                            @foreach ($childrenByParent->get($category->id, collect()) as $child)
                                <label class="ml-5 flex cursor-pointer items-center gap-2.5 text-xs text-muted hover:text-ink">
                                    <input
                                        type="checkbox"
                                        value="{{ $child->id }}"
                                        wire:model.live="categories"
                                        class="checkbox checkbox-primary checkbox-xs rounded"
                                    >
                                    <span class="leading-5">{{ $child->name }}</span>
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                </fieldset>

                {{-- Trình độ --}}
                <fieldset class="mt-5 border-t border-line pt-5">
                    <legend class="text-xs font-semibold text-ink">Trình độ</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        @foreach ($levelLabels as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input
                                    type="checkbox"
                                    value="{{ $value }}"
                                    wire:model.live="levels"
                                    class="checkbox checkbox-primary checkbox-sm rounded"
                                >
                                <span class="leading-5">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Học phí --}}
                <fieldset class="mt-5 border-t border-line pt-5">
                    <legend class="text-xs font-semibold text-ink">Học phí</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        @foreach ($priceLabels as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input
                                    type="radio"
                                    name="desktop-price-filter"
                                    value="{{ $value }}"
                                    wire:model.live="price"
                                    class="radio radio-primary radio-sm"
                                >
                                <span class="leading-5">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Đánh giá --}}
                <fieldset class="mt-5 border-t border-line pt-5">
                    <legend class="text-xs font-semibold text-ink">Đánh giá</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                            <input
                                type="radio"
                                name="desktop-rating-filter"
                                value=""
                                wire:model.live="minRating"
                                class="radio radio-primary radio-sm"
                            >
                            <span class="leading-5">Tất cả đánh giá</span>
                        </label>
                        @foreach ($ratingLabels as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input
                                    type="radio"
                                    name="desktop-rating-filter"
                                    value="{{ $value }}"
                                    wire:model.live="minRating"
                                    class="radio radio-primary radio-sm"
                                >
                                <span class="leading-5">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </aside>

            {{-- Cột kết quả --}}
            <div class="min-w-0">
                {{-- Thanh điều khiển Mobile (Figma student-07-mobile-kham-pha) --}}
                <div class="mb-4 flex items-center gap-3 lg:hidden">
                    <button
                        type="button"
                        wire:click="toggleMobileFilters"
                        class="btn min-h-11 rounded-xl border border-line bg-surface px-4 text-sm font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Bộ lọc{{ $activeFilterCount > 0 ? ' ('.$activeFilterCount.')' : '' }}
                    </button>

                    <label for="mobile-catalog-sort" class="sr-only">Sắp xếp</label>
                    <select
                        id="mobile-catalog-sort"
                        wire:model.live="sort"
                        class="select min-h-11 flex-1 rounded-xl border border-line bg-surface text-sm font-semibold text-ink"
                    >
                        <option value="popular">Phổ biến nhất</option>
                        <option value="newest">Mới nhất</option>
                        <option value="rating_desc">Đánh giá cao nhất</option>
                        <option value="price_asc">Giá thấp → cao</option>
                        <option value="price_desc">Giá cao → thấp</option>
                    </select>
                </div>

                {{-- Thanh kết quả + Sắp xếp Desktop --}}
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="font-heading text-lg font-bold text-ink">
                        {{ $courses->total() }} khóa học
                    </p>

                    <div class="hidden items-center gap-2 lg:flex">
                        <label for="desktop-catalog-sort" class="sr-only">Sắp xếp khóa học</label>
                        <select
                            id="desktop-catalog-sort"
                            wire:model.live="sort"
                            class="select min-h-11 rounded-xl border border-line bg-surface pr-9 text-sm font-semibold text-ink focus:border-brand"
                        >
                            <option value="popular">Phổ biến nhất</option>
                            <option value="newest">Mới nhất</option>
                            <option value="rating_desc">Đánh giá cao nhất</option>
                            <option value="price_asc">Giá thấp → cao</option>
                            <option value="price_desc">Giá cao → thấp</option>
                        </select>
                    </div>
                </div>

                {{-- Active Filter Chips --}}
                @if ($hasAnyFilter)
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if (trim($q) !== '')
                            <button
                                type="button"
                                wire:click="clearSearch"
                                class="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-tint px-3 py-1 text-xs font-medium text-brand hover:bg-tint/80"
                            >
                                <span>Từ khóa: {{ trim($q) }}</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        @endif

                        @foreach ($selectedCategories as $selectedCat)
                            <button
                                type="button"
                                wire:click="removeCategory({{ $selectedCat->id }})"
                                class="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-tint px-3 py-1 text-xs font-medium text-brand hover:bg-tint/80"
                            >
                                <span>{{ $selectedCat->name }}</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        @endforeach

                        @foreach ($selectedLevels as $selectedLevel)
                            <button
                                type="button"
                                wire:click="removeLevel('{{ $selectedLevel }}')"
                                class="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-tint px-3 py-1 text-xs font-medium text-brand hover:bg-tint/80"
                            >
                                <span>{{ $levelLabels[$selectedLevel] ?? $selectedLevel }}</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        @endforeach

                        @if ($price !== 'all')
                            <button
                                type="button"
                                wire:click="clearPrice"
                                class="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-tint px-3 py-1 text-xs font-medium text-brand hover:bg-tint/80"
                            >
                                <span>{{ $priceLabels[$price] ?? $price }}</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        @endif

                        @if ($minRating !== '')
                            <button
                                type="button"
                                wire:click="clearMinRating"
                                class="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-tint px-3 py-1 text-xs font-medium text-brand hover:bg-tint/80"
                            >
                                <span>{{ $ratingLabels[$minRating] ?? $minRating }}</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        @endif

                        <button
                            type="button"
                            wire:click="clearAllFilters"
                            class="px-2 text-xs font-semibold text-brand hover:text-brand-hover"
                        >
                            Xóa tất cả
                        </button>
                    </div>
                @endif

                {{-- Lưới khóa học hoặc trạng thái rỗng --}}
                <div wire:loading.class="opacity-60" class="mt-6 transition-opacity">
                    @if ($courses->isEmpty())
                        <section class="flex flex-col items-center justify-center rounded-2xl border border-line bg-surface px-6 py-16 text-center">
                            <svg class="size-12 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="10" cy="10" r="6" />
                                <path d="m15 15 6 6" />
                            </svg>
                            <h2 class="mt-5 font-heading text-xl font-bold text-ink">
                                Không tìm thấy khóa học phù hợp
                            </h2>
                            <p class="mt-2 max-w-md text-sm leading-6 text-muted">
                                Thử thay đổi từ khóa hoặc xóa bớt bộ lọc để khám phá thêm các khóa học khác trên Learnova.
                            </p>
                            @if ($hasAnyFilter)
                                <button
                                    type="button"
                                    wire:click="clearAllFilters"
                                    class="btn mt-6 min-h-11 rounded-xl border border-line bg-surface px-5 text-sm font-semibold text-ink shadow-none hover:bg-canvas"
                                >
                                    Xóa bộ lọc
                                </button>
                            @endif
                        </section>
                    @else
                        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($courses as $course)
                                <div wire:key="catalog-course-{{ $course->id }}">
                                    <x-course.card :course="$course" />
                                </div>
                            @endforeach
                        </div>

                        @if ($courses->hasPages())
                            <div class="mt-8 flex flex-wrap items-center justify-between gap-4">
                                <p class="text-xs text-muted">
                                    Hiển thị {{ $courses->firstItem() }}–{{ $courses->lastItem() }} trong {{ $courses->total() }} khóa học
                                </p>
                                <div>
                                    {{ $courses->links() }}
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- Modal Bộ lọc cho Mobile --}}
    @if ($showMobileFilters)
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="mobile-filters-title"
            x-on:keydown.escape.window="$wire.toggleMobileFilters()"
            class="modal modal-open bg-ink/40 lg:hidden"
        >
            <div class="modal-box max-h-[85vh] overflow-y-auto rounded-2xl border border-line bg-surface p-6">
                <div class="flex items-center justify-between">
                    <h2 id="mobile-filters-title" class="font-heading text-lg font-bold text-ink">Bộ lọc khóa học</h2>
                    <button
                        type="button"
                        wire:click="toggleMobileFilters"
                        class="btn btn-sm btn-ghost text-muted"
                        aria-label="Đóng bộ lọc"
                    >
                        ✕
                    </button>
                </div>

                <fieldset class="mt-5 border-t border-line pt-4">
                    <legend class="text-xs font-semibold text-ink">Chủ đề</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        @foreach ($rootCategories as $category)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input type="checkbox" value="{{ $category->id }}" wire:model.live="categories" class="checkbox checkbox-primary checkbox-sm rounded">
                                <span>{{ $category->name }}</span>
                            </label>
                            @foreach ($childrenByParent->get($category->id, collect()) as $child)
                                <label class="ml-5 flex cursor-pointer items-center gap-2.5 text-xs text-muted">
                                    <input type="checkbox" value="{{ $child->id }}" wire:model.live="categories" class="checkbox checkbox-primary checkbox-xs rounded">
                                    <span>{{ $child->name }}</span>
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-5 border-t border-line pt-4">
                    <legend class="text-xs font-semibold text-ink">Trình độ</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        @foreach ($levelLabels as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input type="checkbox" value="{{ $value }}" wire:model.live="levels" class="checkbox checkbox-primary checkbox-sm rounded">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-5 border-t border-line pt-4">
                    <legend class="text-xs font-semibold text-ink">Học phí</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        @foreach ($priceLabels as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input type="radio" name="mobile-price-filter" value="{{ $value }}" wire:model.live="price" class="radio radio-primary radio-sm">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-5 border-t border-line pt-4">
                    <legend class="text-xs font-semibold text-ink">Đánh giá</legend>
                    <div class="mt-3 flex flex-col gap-2.5">
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                            <input type="radio" name="mobile-rating-filter" value="" wire:model.live="minRating" class="radio radio-primary radio-sm">
                            <span>Tất cả đánh giá</span>
                        </label>
                        @foreach ($ratingLabels as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                                <input type="radio" name="mobile-rating-filter" value="{{ $value }}" wire:model.live="minRating" class="radio radio-primary radio-sm">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="mt-6 grid grid-cols-2 gap-3">
                    <button
                        type="button"
                        wire:click="clearAllFilters"
                        class="btn min-h-11 rounded-xl border border-line bg-surface text-sm font-semibold text-ink shadow-none"
                    >
                        Xóa bộ lọc
                    </button>
                    <button
                        type="button"
                        wire:click="toggleMobileFilters"
                        class="btn btn-primary min-h-11 rounded-xl border-0 bg-brand text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        Xem {{ $courses->total() }} khóa học
                    </button>
                </div>
            </div>
            <button type="button" wire:click="toggleMobileFilters" class="modal-backdrop cursor-default" aria-label="Đóng bộ lọc">
                Đóng
            </button>
        </div>
    @endif
</div>
