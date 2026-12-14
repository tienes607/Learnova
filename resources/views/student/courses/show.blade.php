@extends('layouts.student', [
    'title' => $detail['title'],
    'activeNav' => 'catalog',
])

@php
    use App\Models\Course;
    use App\Services\CourseThumbnailStorage;

    $course = $detail['course'];
    $revision = $detail['revision'];
    $category = $detail['category'];
    $totals = $detail['totals'];
    $reviewSummary = $detail['review_summary'];
    $reviews = $detail['reviews'];
    $viewerReview = $detail['viewer_review'];
    $canReview = $detail['can_review'];
    $instructor = $detail['instructor'];
    $ctaState = $detail['cta_state'];
    $isFree = $detail['is_free'];

    $levelLabels = [
        'beginner' => 'Người mới bắt đầu',
        'intermediate' => 'Trung cấp',
        'advanced' => 'Nâng cao',
    ];

    $hasManagedThumbnail = is_string($detail['thumbnail']) && CourseThumbnailStorage::isManagedPath($detail['thumbnail']);
    $effectivePriceText = Course::formatVnd($course->effective_price);
    $showPurchase = $ctaState === 'can_buy' || ($ctaState === 'guest' && ! $isFree);
    $purchaseLabel = $confirmPurchase ? 'Xác nhận mua khóa học' : 'Mua khóa học ngay';

    $durationMinutes = (int) $totals['duration_minutes'];
    $durationText = match (true) {
        $durationMinutes >= 60 => intdiv($durationMinutes, 60).' giờ'.($durationMinutes % 60 > 0 ? ' '.($durationMinutes % 60).' phút' : ''),
        $durationMinutes > 0 => $durationMinutes.' phút',
        default => null,
    };

    $instructorInitials = collect(preg_split('/\s+/u', trim($instructor['name']), -1, PREG_SPLIT_NO_EMPTY))
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8'))
        ->pipe(fn ($parts): string => $parts->isEmpty() ? 'GV' : ($parts->count() === 1 ? mb_substr($parts->first(), 0, 2, 'UTF-8') : $parts->first().$parts->last()));

    $featuredReview = $reviews->first();
@endphp

@section('content')
    <div class="pb-24 lg:pb-0">
        @if ($showPurchase)
            <form id="course-order" method="post" action="{{ route('orders.store', $course) }}">
                @csrf
                @if ($checkoutKey !== null)
                    <input type="hidden" name="checkout_key" value="{{ $checkoutKey }}">
                @endif
            </form>
        @endif
        @if ($errors->hasAny(['order', 'checkout_key']))
            <p role="alert" class="mx-auto max-w-[1280px] bg-danger-bg px-4 py-3 text-sm font-medium text-danger sm:px-6 lg:px-8">
                {{ $errors->first('order') ?: $errors->first('checkout_key') }}
            </p>
        @endif
        {{-- 1. Hero Section + Sticky Purchase Card (Figma student-03-chi-tiet) --}}
        <section class="border-b border-line bg-surface">
            <div class="mx-auto grid w-full max-w-[1280px] items-start gap-8 px-4 py-8 sm:px-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-12 lg:px-8 lg:py-12">
                {{-- Cột thông tin chính --}}
                <div>
                    <nav aria-label="Đường dẫn" class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
                        <a href="{{ route('catalog.index') }}" class="hover:text-ink">Khám phá</a>
                        @if ($category !== null)
                            @if ($category['parent'] !== null)
                                <span aria-hidden="true">/</span>
                                <a href="{{ route('catalog.index', ['categories' => [$category['parent']['id']]]) }}" class="hover:text-ink">
                                    {{ $category['parent']['name'] }}
                                </a>
                            @endif
                            <span aria-hidden="true">/</span>
                            <a href="{{ route('catalog.index', ['categories' => [$category['id']]]) }}" class="hover:text-ink">
                                {{ $category['name'] }}
                            </a>
                        @endif
                        <span aria-hidden="true">/</span>
                        <span class="truncate text-ink">{{ $detail['title'] }}</span>
                    </nav>

                    {{-- Ảnh/Minh họa trên Mobile --}}
                    <div class="mt-5 overflow-hidden rounded-2xl border border-line lg:hidden">
                        @if ($hasManagedThumbnail)
                            <img
                                src="{{ route('catalog.courses.thumbnail', $course) }}"
                                alt="Ảnh đại diện khóa học {{ $detail['title'] }}"
                                class="aspect-video w-full object-cover"
                            >
                        @else
                            <div class="flex aspect-video flex-col justify-between bg-[#151C38] p-5 text-white" aria-hidden="true">
                                <div class="flex items-center justify-between text-[11px] font-semibold tracking-wider text-white/75 uppercase">
                                    <span>Learnova Lab</span>
                                    <span>&lt;/&gt;</span>
                                </div>
                                <div class="flex items-center gap-4">
                                    <div class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-surface font-heading text-lg font-bold text-brand">&lt;/&gt;</div>
                                    <div class="flex flex-1 flex-col gap-2">
                                        <div class="h-1.5 w-full rounded-full bg-white/85"></div>
                                        <div class="h-1.5 w-4/5 rounded-full bg-white/75"></div>
                                        <div class="h-1.5 w-3/5 rounded-full bg-white/45"></div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    @if ($detail['level'] !== null && isset($levelLabels[$detail['level']]))
                        <span class="mt-5 inline-flex items-center rounded-full bg-tint px-3.5 py-1 text-[11px] font-semibold tracking-wider text-brand uppercase">
                            {{ $levelLabels[$detail['level']] }}
                        </span>
                    @elseif ($category !== null)
                        <span class="mt-5 inline-flex items-center rounded-full bg-tint px-3.5 py-1 text-[11px] font-semibold tracking-wider text-brand uppercase">
                            {{ $category['name'] }}
                        </span>
                    @endif

                    <h1 class="mt-4 font-heading text-3xl leading-tight font-bold tracking-tight text-ink sm:text-[40px] sm:leading-[50px]">
                        {{ $detail['title'] }}
                    </h1>

                    @if ($detail['short_description'] !== null)
                        <p class="mt-4 max-w-2xl text-base leading-7 text-muted">
                            {{ $detail['short_description'] }}
                        </p>
                    @endif

                    <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">
                        <div class="flex items-center gap-1.5">
                            <svg class="size-4 shrink-0 text-amber-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 0 0 .95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 0 0-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 0 0-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 0 0-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 0 0 .951-.69l1.07-3.292Z" />
                            </svg>
                            @if ($reviewSummary['total'] > 0 && $reviewSummary['average'] !== null)
                                <span class="font-bold text-ink">{{ number_format($reviewSummary['average'], 1) }}</span>
                                <span>({{ $reviewSummary['total'] }} đánh giá)</span>
                            @else
                                <span>Chưa có đánh giá</span>
                            @endif
                        </div>

                        <span aria-hidden="true">·</span>
                        <span>{{ $detail['active_learners_count'] }} học viên</span>
                    </div>

                    <p class="mt-2.5 text-xs leading-5 text-muted">
                        Giảng viên <span class="font-semibold text-ink">{{ $instructor['name'] }}</span>
                        · Tiếng Việt
                        @if ($revision->created_at !== null)
                            · Cập nhật {{ $revision->created_at->format('m/Y') }}
                        @endif
                    </p>
                </div>

                {{-- Thẻ giá & hành động CTA trên Desktop --}}
                <aside aria-label="Thông tin đăng ký khóa học" class="hidden rounded-2xl border border-line bg-surface p-5 shadow-xs lg:block">
                    @if ($hasManagedThumbnail)
                        <div class="overflow-hidden rounded-xl border border-line bg-canvas">
                            <img
                                src="{{ route('catalog.courses.thumbnail', $course) }}"
                                alt="Ảnh đại diện khóa học {{ $detail['title'] }}"
                                class="aspect-video w-full object-cover"
                            >
                        </div>
                    @else
                        <div class="flex aspect-video flex-col justify-between rounded-xl bg-[#151C38] p-5 text-white" aria-hidden="true">
                            <div class="flex items-center justify-between text-[11px] font-semibold tracking-wider text-white/75 uppercase">
                                <span>Learnova Lab</span>
                                <span>&lt;/&gt;</span>
                            </div>
                            <div class="flex items-center gap-4">
                                <div class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-surface font-heading text-lg font-bold text-brand">&lt;/&gt;</div>
                                <div class="flex flex-1 flex-col gap-2">
                                    <div class="h-1.5 w-full rounded-full bg-white/85"></div>
                                    <div class="h-1.5 w-4/5 rounded-full bg-white/75"></div>
                                    <div class="h-1.5 w-3/5 rounded-full bg-white/45"></div>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="mt-5 tabular-nums">
                        <p class="font-heading text-[28px] leading-[36px] font-bold text-ink">
                            {{ $effectivePriceText }}
                        </p>
                        @if ($course->sale_price !== null)
                            <p class="mt-0.5 text-sm text-muted line-through">
                                {{ Course::formatVnd($course->price) }}
                            </p>
                        @endif
                        <p class="mt-1.5 text-xs text-muted">Truy cập nội dung khóa học trọn đời</p>
                    </div>

                    {{-- CTA xác định từ server theo entitlement / ownership (OD-11) --}}
                    <div class="mt-5">
                        @if ($ctaState === 'enrolled')
                            <div class="rounded-xl bg-success-bg px-4 py-3 text-xs font-semibold text-success">
                                Bạn đã có quyền học khóa học này.
                            </div>
                            <button
                                type="button"
                                disabled
                                aria-disabled="true"
                                title="Không gian học tập đang được hoàn thiện"
                                class="btn mt-3 min-h-[46px] w-full cursor-not-allowed rounded-xl border border-line bg-canvas text-sm font-semibold text-muted shadow-none"
                            >
                                Vào học ngay
                            </button>
                            <p class="mt-2 text-center text-[11px] text-muted">
                                Không gian học tập đang được hoàn thiện.
                            </p>
                        @elseif ($ctaState === 'revoked')
                            <div role="alert" class="rounded-xl bg-danger-bg px-4 py-3 text-xs leading-5 font-medium text-danger">
                                Quyền học của bạn cho khóa học này hiện đang bị thu hồi. Vui lòng liên hệ quản trị viên để được hỗ trợ.
                            </div>
                        @elseif ($ctaState === 'owner')
                            <div class="rounded-xl bg-tint px-4 py-3 text-xs leading-5 font-medium text-brand">
                                Bạn là giảng viên sở hữu khóa học này (không thể tự mua khóa của mình).
                            </div>
                            @if (config('course-basic.enabled') === true)
                                <a
                                    href="{{ route('instructor.courses.index') }}"
                                    class="btn mt-3 min-h-[46px] w-full rounded-xl border border-line bg-surface text-sm font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                                >
                                    Về không gian giảng viên
                                </a>
                            @endif
                        @elseif ($showPurchase)
                            <button
                                type="submit" form="course-order"
                                class="btn btn-primary min-h-[46px] w-full rounded-xl border-0 bg-brand text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                            >
                                {{ $ctaState === 'guest' ? 'Đăng nhập để mua khóa học' : $purchaseLabel }}
                            </button>
                            <p class="mt-2 text-center text-xs text-muted">Thanh toán qua VNPAY trong 60 phút kể từ khi tạo đơn.</p>
                        @elseif ($ctaState === 'guest')
                            <a
                                href="{{ route('login') }}"
                                class="btn btn-primary min-h-[46px] w-full rounded-xl border-0 bg-brand text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                            >
                                Đăng nhập để đăng ký miễn phí
                            </a>
                        @elseif ($ctaState === 'can_enroll_free')
                            <button
                                type="button"
                                disabled
                                aria-disabled="true"
                                title="Chức năng đăng ký miễn phí đang được hoàn thiện"
                                class="btn btn-primary min-h-[46px] w-full cursor-not-allowed rounded-xl border-0 bg-brand/70 text-sm font-semibold text-white shadow-none"
                            >
                                Đăng ký học miễn phí
                            </button>
                            <p class="mt-2 text-center text-[11px] text-muted">
                                Chức năng đăng ký miễn phí đang được hoàn thiện.
                            </p>
                        @elseif ($ctaState === 'unavailable')
                            <p class="rounded-xl bg-warning-bg px-4 py-3 text-xs text-warning">VNPAY chưa hỗ trợ thanh toán số tiền này.</p>
                        @else
                            <div role="alert" class="rounded-xl bg-danger-bg px-4 py-3 text-xs leading-5 font-medium text-danger">
                                Tài khoản hiện không thể thực hiện đăng ký khóa học.
                            </div>
                        @endif
                    </div>

                    {{-- Khóa học bao gồm (dữ liệu thật theo MVP, không certificate) --}}
                    <div class="mt-5 border-t border-line pt-5">
                        <h2 class="text-xs font-bold text-ink">Khóa học bao gồm</h2>
                        <ul class="mt-3 flex flex-col gap-2.5 text-xs text-muted">
                            <li class="flex items-center gap-2.5">
                                <svg class="size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6.5 4.5 15.5 10l-9 5.5v-11Z" />
                                </svg>
                                <span>
                                    {{ $totals['lessons'] }} bài học{{ $durationText !== null ? ' · '.$durationText : '' }}
                                </span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <svg class="size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M4 5.5h12M4 10h12M4 14.5h8" />
                                </svg>
                                <span>{{ $totals['sections'] }} chương học theo lộ trình</span>
                            </li>
                            @if ($totals['documents'] > 0)
                                <li class="flex items-center gap-2.5">
                                    <svg class="size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M10 3.5v9m0 0-3-3m3 3 3-3M4 14.5v2h12v-2" />
                                    </svg>
                                    <span>{{ $totals['documents'] }} tài liệu đính kèm</span>
                                </li>
                            @endif
                            <li class="flex items-center gap-2.5">
                                <svg class="size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="10" cy="10" r="7" />
                                    <path d="M10 6.5V10l2.5 1.5" />
                                </svg>
                                <span>Quyền học trọn đời, tự chủ tiến độ</span>
                            </li>
                        </ul>
                    </div>
                </aside>
            </div>
        </section>

        {{-- 2. Nội dung chi tiết 4 tab (Tổng quan · Nội dung · Giảng viên · Đánh giá) --}}
        <section class="bg-canvas py-10 lg:py-12">
            <div class="mx-auto grid w-full max-w-[1280px] items-start gap-8 px-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-12 lg:px-8">
                <div data-course-tabs-root>
                    {{-- Thanh 4 tab --}}
                    <div role="tablist" aria-label="Nội dung chi tiết khóa học" class="flex flex-wrap items-center gap-6 border-b border-line">
                        <button
                            type="button"
                            role="tab"
                            id="tab-overview"
                            aria-controls="panel-overview"
                            aria-selected="true"
                            data-tab-target="overview"
                            class="min-h-11 border-b-2 border-brand pb-3 text-sm font-semibold text-brand transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            Tổng quan
                        </button>
                        <button
                            type="button"
                            role="tab"
                            id="tab-curriculum"
                            aria-controls="panel-curriculum"
                            aria-selected="false"
                            data-tab-target="curriculum"
                            class="min-h-11 border-b-2 border-transparent pb-3 text-sm font-medium text-muted transition-colors hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            Nội dung
                        </button>
                        <button
                            type="button"
                            role="tab"
                            id="tab-instructor"
                            aria-controls="panel-instructor"
                            aria-selected="false"
                            data-tab-target="instructor"
                            class="min-h-11 border-b-2 border-transparent pb-3 text-sm font-medium text-muted transition-colors hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            Giảng viên
                        </button>
                        <button
                            type="button"
                            role="tab"
                            id="tab-reviews"
                            aria-controls="panel-reviews"
                            aria-selected="false"
                            data-tab-target="reviews"
                            class="min-h-11 border-b-2 border-transparent pb-3 text-sm font-medium text-muted transition-colors hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            Đánh giá ({{ $reviewSummary['total'] }})
                        </button>
                    </div>

                    {{-- Tab 1: Tổng quan --}}
                    <div id="panel-overview" role="tabpanel" aria-labelledby="tab-overview" data-tab-panel="overview" class="mt-8 flex flex-col gap-10">
                        @if ($detail['objectives'] !== [])
                            <section aria-labelledby="objectives-heading">
                                <h2 id="objectives-heading" class="font-heading text-2xl font-bold text-ink">
                                    Sau khóa học, bạn có thể
                                </h2>
                                <ul class="mt-4 flex flex-col gap-3">
                                    @foreach ($detail['objectives'] as $objective)
                                        <li class="flex items-start gap-3 text-sm leading-6 text-ink">
                                            <svg class="mt-1 size-4 shrink-0 text-success" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="m4.5 10.5 3.5 3.5 7.5-8" />
                                            </svg>
                                            <span>{{ $objective }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        @if ($detail['description'] !== null)
                            <section aria-labelledby="description-heading">
                                <h2 id="description-heading" class="font-heading text-2xl font-bold text-ink">
                                    Giới thiệu khóa học
                                </h2>
                                <div class="mt-3 whitespace-pre-line text-sm leading-7 text-ink">
                                    {{ $detail['description'] }}
                                </div>
                            </section>
                        @endif

                        @if ($detail['prerequisites'] !== [])
                            <section aria-labelledby="prerequisites-heading">
                                <h2 id="prerequisites-heading" class="font-heading text-xl font-bold text-ink">
                                    Yêu cầu đầu vào
                                </h2>
                                <ul class="mt-3 list-inside list-disc space-y-1.5 text-sm leading-6 text-muted">
                                    @foreach ($detail['prerequisites'] as $prerequisite)
                                        <li>{{ $prerequisite }}</li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        <section aria-labelledby="overview-curriculum-heading">
                            <h2 id="overview-curriculum-heading" class="font-heading text-2xl font-bold text-ink">
                                Nội dung khóa học
                            </h2>
                            <div class="mt-2">
                                <x-course.curriculum
                                    :sections="$detail['sections']"
                                    :totals="$totals"
                                    :initial-limit="4"
                                    instance-id="overview-curriculum"
                                />
                            </div>
                        </section>

                        <section aria-labelledby="overview-reviews-heading" class="rounded-2xl border border-line bg-surface p-6 sm:p-7">
                            <h2 id="overview-reviews-heading" class="font-heading text-2xl font-bold text-ink">
                                Học viên nói gì?
                            </h2>

                            @if ($reviewSummary['total'] > 0 && $reviewSummary['average'] !== null)
                                <div class="mt-4 flex flex-wrap items-baseline gap-4">
                                    <p class="font-heading text-4xl font-bold text-ink">
                                        {{ number_format($reviewSummary['average'], 1) }} / 5
                                    </p>
                                    <p class="text-xs font-semibold text-ink">
                                        Từ {{ $reviewSummary['total'] }} đánh giá hợp lệ
                                    </p>
                                </div>

                                @if ($featuredReview !== null && filled($featuredReview->comment))
                                    <blockquote class="mt-5 text-sm leading-6 text-ink italic">
                                        “{{ $featuredReview->comment }}”
                                    </blockquote>
                                    <p class="mt-2 text-xs text-muted">
                                        {{ $featuredReview->enrollment?->learner?->name ?? 'Học viên Learnova' }} · Đã tham gia khóa học
                                    </p>
                                @endif
                            @else
                                <p class="mt-3 text-sm text-muted">
                                    Khóa học này chưa có đánh giá nào từ học viên.
                                </p>
                            @endif
                        </section>
                    </div>

                    {{-- Tab 2: Nội dung (đầy đủ tất cả chương) --}}
                    <div id="panel-curriculum" role="tabpanel" aria-labelledby="tab-curriculum" data-tab-panel="curriculum" class="mt-8 hidden">
                        <h2 class="font-heading text-2xl font-bold text-ink">Chương trình học đầy đủ</h2>
                        <div class="mt-2">
                            <x-course.curriculum
                                :sections="$detail['sections']"
                                :totals="$totals"
                                :initial-limit="0"
                                instance-id="full-curriculum"
                            />
                        </div>
                    </div>

                    {{-- Tab 3: Giảng viên (chỉ dữ liệu công khai theo MVP §6) --}}
                    <div id="panel-instructor" role="tabpanel" aria-labelledby="tab-instructor" data-tab-panel="instructor" class="mt-8 hidden">
                        <article class="rounded-2xl border border-line bg-surface p-6 sm:p-7">
                            <div class="flex flex-wrap items-center gap-4">
                                <div class="inline-flex size-16 shrink-0 items-center justify-center rounded-full bg-tint font-heading text-xl font-bold text-brand select-none">
                                    {{ $instructorInitials }}
                                </div>
                                <div>
                                    <h2 class="font-heading text-xl font-bold text-ink">{{ $instructor['name'] }}</h2>
                                    <p class="mt-1 text-xs text-muted">
                                        {{ $instructor['published_courses_count'] }} khóa học công khai · {{ $instructor['total_learners_count'] }} lượt học viên
                                    </p>
                                </div>
                            </div>

                            @if ($instructor['bio'] !== null)
                                <div class="mt-5">
                                    <h3 class="text-xs font-bold tracking-wider text-muted uppercase">Giới thiệu</h3>
                                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-ink">{{ $instructor['bio'] }}</p>
                                </div>
                            @endif

                            @if ($instructor['experience'] !== null)
                                <div class="mt-5">
                                    <h3 class="text-xs font-bold tracking-wider text-muted uppercase">Kinh nghiệm giảng dạy &amp; chuyên môn</h3>
                                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-ink">{{ $instructor['experience'] }}</p>
                                </div>
                            @endif

                            @if ($instructor['bio'] === null && $instructor['experience'] === null)
                                <p class="mt-5 text-sm text-muted">
                                    Giảng viên trên nền tảng Learnova.
                                </p>
                            @endif
                        </article>
                    </div>

                    {{-- Tab 4: Đánh giá --}}
                    <div id="panel-reviews" role="tabpanel" aria-labelledby="tab-reviews" data-tab-panel="reviews" class="mt-8 hidden scroll-mt-24">
                        <div class="rounded-2xl border border-line bg-surface p-6 sm:p-7">
                            <h2 class="font-heading text-2xl font-bold text-ink">Đánh giá từ học viên</h2>

                            @if (session('review_deleted'))
                                <p role="status" class="mt-3 text-sm font-medium text-success">Đã xóa đánh giá.</p>
                            @endif
                            @if (session('review_saved'))
                                <p role="status" class="mt-3 text-sm font-medium text-success">Đã lưu đánh giá của bạn.</p>
                            @endif
                            @if ($viewerReview?->trashed())
                                <p role="status" class="mt-3 text-sm text-muted">
                                    Bạn đã xóa đánh giá cho khóa học này. Đánh giá đã xóa không thể gửi lại.
                                </p>
                            @endif

                            @if ($canReview)
                                <section aria-labelledby="your-review-heading" class="mt-5 rounded-xl border border-line bg-canvas p-5">
                                    <h3 id="your-review-heading" class="font-heading text-lg font-bold text-ink">
                                        {{ $viewerReview === null ? 'Viết đánh giá khóa học' : 'Đánh giá của bạn' }}
                                    </h3>
                                    @if ($viewerReview?->status === 'hidden')
                                        <p role="status" class="mt-2 rounded-lg bg-warning-bg px-3 py-2 text-sm text-warning">
                                            Đánh giá đang được ẩn để quản trị viên xem xét. Khi cập nhật, đánh giá vẫn giữ trạng thái ẩn.
                                        </p>
                                    @else
                                        <p class="mt-1 text-sm text-muted">Chia sẻ nhận xét và chấm từ 1 đến 5 sao.</p>
                                    @endif

                                    <form
                                        method="post"
                                        action="{{ $viewerReview === null ? route('reviews.store', $course) : route('reviews.update', $viewerReview) }}"
                                        class="mt-4 flex flex-col gap-4"
                                    >
                                        @csrf
                                        @if ($viewerReview !== null)
                                            @method('PUT')
                                        @endif

                                        <fieldset>
                                            <legend class="text-sm font-semibold text-ink">Bạn đánh giá khóa học này thế nào?</legend>
                                            <div class="mt-2 flex flex-wrap gap-2">
                                                @foreach ([1, 2, 3, 4, 5] as $star)
                                                    <label class="cursor-pointer">
                                                        <input
                                                            type="radio"
                                                            name="rating"
                                                            value="{{ $star }}"
                                                            class="peer sr-only"
                                                            @checked((int) old('rating', $viewerReview?->rating) === $star)
                                                        >
                                                        <span class="inline-flex min-h-11 items-center gap-1 rounded-lg border border-line bg-surface px-3 text-sm font-semibold text-muted transition-colors peer-checked:border-amber-400 peer-checked:bg-warning-bg peer-checked:text-amber-700 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">
                                                            <span aria-hidden="true">★</span>
                                                            <span>{{ $star }}</span>
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error('rating')
                                                <p role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </fieldset>

                                        <div>
                                            <label for="review-comment" class="text-sm font-semibold text-ink">Nhận xét</label>
                                            <textarea
                                                id="review-comment"
                                                name="comment"
                                                rows="4"
                                                placeholder="Chia sẻ trải nghiệm học tập của bạn (không bắt buộc)"
                                                class="learnova-control mt-2"
                                            >{{ old('comment', $viewerReview?->comment ?? '') }}</textarea>
                                            @error('comment')
                                                <p role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        @error('review')
                                            <p role="alert" class="text-sm text-danger">{{ $message }}</p>
                                        @enderror

                                        <button type="submit" class="learnova-primary self-start">
                                            {{ $viewerReview === null ? 'Gửi đánh giá' : 'Lưu thay đổi' }}
                                        </button>
                                    </form>

                                    @if ($viewerReview?->status === 'hidden')
                                        <form method="post" action="{{ route('reviews.destroy', $viewerReview) }}" class="mt-3">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded py-2 text-sm font-medium text-danger hover:underline">
                                                Xóa đánh giá của tôi
                                            </button>
                                        </form>
                                    @endif
                                </section>
                            @endif

                            @if ($reviewSummary['total'] === 0)
                                <p class="mt-3 text-sm text-muted">
                                    Chưa có đánh giá nào cho khóa học này.
                                </p>
                            @else
                                <div class="mt-5 grid gap-6 border-b border-line pb-6 sm:grid-cols-[160px_minmax(0,1fr)] sm:items-center">
                                    <div>
                                        <p class="font-heading text-4xl font-bold text-ink">
                                            {{ number_format((float) $reviewSummary['average'], 1) }}
                                        </p>
                                        <p class="mt-1 text-xs text-muted">{{ $reviewSummary['total'] }} đánh giá hợp lệ</p>
                                    </div>

                                    <div class="flex flex-col gap-2">
                                        @foreach ([5, 4, 3, 2, 1] as $star)
                                            @php
                                                $count = $reviewSummary['breakdown'][$star] ?? 0;
                                                $percent = $reviewSummary['total'] > 0 ? (int) round(($count / $reviewSummary['total']) * 100) : 0;
                                            @endphp
                                            <div class="flex items-center gap-3 text-xs">
                                                <span class="w-12 shrink-0 font-medium text-ink">{{ $star }} sao</span>
                                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-canvas">
                                                    <div class="h-full rounded-full bg-brand" style="width: {{ $percent }}%"></div>
                                                </div>
                                                <span class="w-8 shrink-0 text-right text-muted tabular-nums">{{ $count }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                <ul class="mt-6 divide-y divide-line">
                                    @foreach ($reviews as $review)
                                        <li id="review-{{ $review->id }}" class="scroll-mt-24 py-5 first:pt-0 last:pb-0">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <p class="text-sm font-semibold text-ink">
                                                    {{ $review->enrollment?->learner?->name ?? 'Học viên Learnova' }}
                                                </p>
                                                <div class="flex items-center gap-2 text-xs text-muted">
                                                    <span class="font-semibold text-amber-600">{{ $review->rating }} / 5 ★</span>
                                                    <span>·</span>
                                                    <span>{{ $review->created_at?->format('d/m/Y') }}</span>
                                                </div>
                                            </div>
                                            @if (filled($review->comment))
                                                <p class="mt-2 whitespace-pre-line text-sm leading-6 text-ink">
                                                    {{ $review->comment }}
                                                </p>
                                            @endif
                                            @auth
                                                @include('student.courses.review-actions', ['review' => $review])
                                            @endauth
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Cột phải: Thông tin phiên bản công khai (thay khối học thử ngoài MVP OD-08) --}}
                <aside aria-label="Tóm tắt khóa học" class="rounded-2xl bg-tint p-6">
                    <p class="text-[11px] font-bold tracking-wider text-brand uppercase">Thông tin xuất bản</p>
                    <h2 class="mt-2 font-heading text-lg font-bold text-ink">
                        Nội dung đã được kiểm duyệt
                    </h2>
                    <p class="mt-2 text-xs leading-5 text-muted">
                        Toàn bộ video bài giảng và tài liệu là nội dung riêng tư dành cho người học có quyền học hợp lệ.
                    </p>
                    <dl class="mt-4 space-y-2 border-t border-brand/15 pt-4 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted">Phiên bản công khai</dt>
                            <dd class="font-semibold text-ink">v{{ $revision->version_no }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted">Chương trình học</dt>
                            <dd class="font-semibold text-ink">{{ $totals['sections'] }} chương · {{ $totals['lessons'] }} bài</dd>
                        </div>
                        @if ($detail['level'] !== null && isset($levelLabels[$detail['level']]))
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-muted">Trình độ</dt>
                                <dd class="font-semibold text-ink">{{ $levelLabels[$detail['level']] }}</dd>
                            </div>
                        @endif
                    </dl>
                </aside>
            </div>
        </section>

        {{-- 3. Thanh mua/đăng ký ghim đáy cho Mobile (Figma student-08-mobile-chi-tiet) --}}
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface px-4 py-3 shadow-lg lg:hidden">
            <div class="mx-auto flex max-w-xl items-center justify-between gap-4">
                <div class="tabular-nums">
                    <p class="font-heading text-lg font-bold text-ink">{{ $effectivePriceText }}</p>
                    @if ($course->sale_price !== null)
                        <p class="text-[11px] text-muted line-through">{{ Course::formatVnd($course->price) }}</p>
                    @endif
                </div>

                @if ($showPurchase)
                    <button
                        type="submit" form="course-order"
                        class="btn btn-primary min-h-11 rounded-xl border-0 bg-brand px-4 text-xs font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        {{ $ctaState === 'guest' ? 'Đăng nhập để mua' : $purchaseLabel }}
                    </button>
                @elseif ($ctaState === 'guest')
                    <a
                        href="{{ route('login') }}"
                        class="btn btn-primary min-h-11 rounded-xl border-0 bg-brand px-5 text-xs font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        Đăng nhập để đăng ký
                    </a>
                @elseif ($ctaState === 'enrolled')
                    <span class="rounded-full bg-success-bg px-3.5 py-2 text-xs font-semibold text-success">
                        Đã có quyền học
                    </span>
                @elseif ($ctaState === 'owner')
                    <span class="rounded-full bg-tint px-3.5 py-2 text-xs font-semibold text-brand">
                        Khóa học của bạn
                    </span>
                @elseif ($ctaState === 'revoked')
                    <span class="rounded-full bg-danger-bg px-3.5 py-2 text-xs font-semibold text-danger">
                        Quyền học bị thu hồi
                    </span>
                @elseif ($ctaState === 'can_enroll_free')
                    <button
                        type="button"
                        disabled
                        aria-disabled="true"
                        class="btn btn-primary min-h-11 cursor-not-allowed rounded-xl border-0 bg-brand/70 px-5 text-xs font-semibold text-white shadow-none"
                    >
                        Đăng ký học miễn phí
                    </button>
                @elseif ($ctaState === 'unavailable')
                    <span class="text-xs text-warning">VNPAY chưa hỗ trợ số tiền này.</span>
                @else
                    <span class="rounded-full bg-danger-bg px-3.5 py-2 text-xs font-semibold text-danger">
                        Tài khoản bị hạn chế
                    </span>
                @endif
            </div>
        </div>
    </div>

    <script>
        (() => {
            const tabRoot = document.querySelector('[data-course-tabs-root]');
            if (tabRoot) {
                const tabs = tabRoot.querySelectorAll('[data-tab-target]');
                const panels = tabRoot.querySelectorAll('[data-tab-panel]');

                const activateTab = (targetName) => {
                    tabs.forEach((tab) => {
                        const isActive = tab.dataset.tabTarget === targetName;
                        tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                        tab.classList.toggle('border-brand', isActive);
                        tab.classList.toggle('text-brand', isActive);
                        tab.classList.toggle('font-semibold', isActive);
                        tab.classList.toggle('border-transparent', !isActive);
                        tab.classList.toggle('text-muted', !isActive);
                        tab.classList.toggle('font-medium', !isActive);
                    });

                    panels.forEach((panel) => {
                        panel.classList.toggle('hidden', panel.dataset.tabPanel !== targetName);
                    });
                };

                tabs.forEach((tab) => {
                    tab.addEventListener('click', () => activateTab(tab.dataset.tabTarget));
                });

                if (/^#(panel-reviews|review-\d+)$/.test(window.location.hash)) {
                    activateTab('reviews');
                    const target = document.getElementById(window.location.hash.slice(1)) ?? document.getElementById('panel-reviews');
                    target.scrollIntoView({ block: 'start' });
                }
            }

            document.querySelectorAll('[data-curriculum-root]').forEach((root) => {
                root.querySelectorAll('[data-accordion-toggle]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const panel = document.getElementById(button.dataset.accordionToggle);
                        if (!panel) return;
                        const isOpen = panel.classList.toggle('hidden') === false;
                        button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                        const icon = button.querySelector('[data-accordion-icon]');
                        if (icon) {
                            icon.classList.toggle('rotate-180', isOpen);
                        }
                    });
                });

                const showAllBtn = root.querySelector('[data-show-all-sections]');
                if (showAllBtn) {
                    showAllBtn.addEventListener('click', () => {
                        root.querySelectorAll('[data-extra-section]').forEach((el) => el.classList.remove('hidden'));
                        showAllBtn.classList.add('hidden');
                    });
                }
            });
        })();
    </script>
@endsection
