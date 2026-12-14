@extends('layouts.student', [
    'title' => 'Trang chủ',
    'activeNav' => 'home',
])

@section('content')
    {{-- 1. Hero Section (Figma student-01-trang-chu) --}}
    <section class="bg-surface">
        <div class="mx-auto grid w-full max-w-[1280px] items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[minmax(0,1fr)_520px] lg:gap-12 lg:px-8 lg:py-20">
            <div>
                <h1 class="font-heading text-4xl leading-tight font-bold tracking-tight text-ink sm:text-5xl lg:text-[56px] lg:leading-[66px]">
                    Học điều mới.<br>
                    Mở lối đi riêng.
                </h1>
                <p class="mt-5 max-w-xl text-base leading-7 text-muted sm:text-lg">
                    Từ kỹ năng đầu tiên đến dự án thực tế. Tìm khóa học phù hợp và tiến về mục tiêu theo nhịp của bạn.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3.5">
                    <a
                        href="{{ route('catalog.index') }}"
                        class="btn btn-primary min-h-[48px] rounded-xl border-0 bg-brand px-6 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        Khám phá khóa học
                    </a>
                    <a
                        href="{{ route('catalog.index', ['price' => 'free']) }}"
                        class="btn min-h-[48px] rounded-xl border border-line bg-surface px-6 text-sm font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                    >
                        Khóa học miễn phí
                    </a>
                </div>

                <p class="mt-6 text-xs leading-5 text-muted">
                    Học mọi lúc · Bài tập thực hành · Theo dõi tiến độ
                </p>
            </div>

            <div class="rounded-[24px] bg-tint p-6 sm:p-7">
                <p class="font-heading text-xl leading-7 font-bold text-ink">
                    Từ ý tưởng<br>
                    đến sản phẩm đầu tiên.
                </p>

                <div class="mt-5 rounded-2xl bg-[#151C38] p-5 text-white" aria-hidden="true">
                    <div class="flex items-center justify-between text-[11px] font-semibold tracking-wider text-white/75 uppercase">
                        <span>Learnova Lab</span>
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m8 18-6-6 6-6M16 6l6 6-6 6M14 4l-4 16" />
                        </svg>
                    </div>
                    <div class="mt-5 flex items-center gap-5">
                        <div class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-surface font-heading text-lg font-bold text-brand">
                            &lt;/&gt;
                        </div>
                        <div class="flex flex-1 flex-col gap-2.5">
                            <div class="h-1.5 w-full rounded-full bg-white/90"></div>
                            <div class="h-1.5 w-4/5 rounded-full bg-white/80"></div>
                            <div class="h-1.5 w-3/5 rounded-full bg-white/45"></div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 rounded-2xl bg-surface p-4">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-ink">Kho khóa học được kiểm duyệt</p>
                        <span class="rounded-full bg-success-bg px-2.5 py-1 text-xs font-semibold text-success">
                            {{ $totalPublicCourses }} khóa học
                        </span>
                    </div>
                    <p class="mt-1.5 text-xs leading-5 text-muted">
                        Video bài giảng và tài liệu thực hành được duyệt nội dung rõ ràng trước khi xuất bản.
                    </p>
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Khóa học công khai theo chủ đề --}}
    <section id="featured-courses" aria-labelledby="featured-courses-heading" class="bg-canvas">
        <div class="mx-auto w-full max-w-[1280px] px-4 py-14 sm:px-6 lg:px-8 lg:py-16">
            <h2 id="featured-courses-heading" class="font-heading text-2xl font-bold tracking-tight text-ink sm:text-[28px] sm:leading-[38px]">
                Bắt đầu từ điều bạn muốn giỏi
            </h2>
            <p class="mt-2 text-sm leading-6 text-muted">
                Khóa học thực tế cho bước tiến tiếp theo của bạn.
            </p>

            {{-- Pill lọc nhanh theo danh mục --}}
            <nav aria-label="Lọc nhanh theo danh mục" class="mt-6 flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('home') }}#featured-courses"
                    @if ($selectedCategoryId === null) aria-current="page" @endif
                    class="inline-flex min-h-10 items-center rounded-full px-4 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $selectedCategoryId === null ? 'bg-brand text-white' : 'border border-line bg-surface text-muted hover:bg-tint/60 hover:text-ink' }}"
                >
                    Tất cả
                </a>
                @foreach ($pillCategories as $category)
                    <a
                        href="{{ route('home', ['category' => $category->id]) }}#featured-courses"
                        @if ($selectedCategoryId === (int) $category->id) aria-current="page" @endif
                        class="inline-flex min-h-10 items-center rounded-full px-4 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand {{ $selectedCategoryId === (int) $category->id ? 'bg-brand text-white' : 'border border-line bg-surface text-muted hover:bg-tint/60 hover:text-ink' }}"
                    >
                        {{ $category->name }}
                    </a>
                @endforeach
            </nav>

            {{-- Lưới 4 khóa học --}}
            @if ($featuredCourses->isEmpty())
                <div class="mt-7 rounded-2xl border border-line bg-surface px-6 py-12 text-center">
                    <p class="font-heading text-lg font-semibold text-ink">Chưa có khóa học công khai trong chủ đề này</p>
                    <p class="mt-2 text-sm text-muted">Bạn có thể xem toàn bộ khóa học đang mở trên Learnova.</p>
                    <a
                        href="{{ route('catalog.index') }}"
                        class="btn btn-primary mt-5 min-h-11 rounded-xl border-0 bg-brand px-5 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        Xem tất cả khóa học
                    </a>
                </div>
            @else
                <div class="mt-7 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($featuredCourses as $course)
                        <x-course.card :course="$course" />
                    @endforeach
                </div>
            @endif

            {{-- Banner chuyển sang Catalog --}}
            <div class="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-tint p-6 sm:px-8 sm:py-7">
                <div>
                    <h3 class="font-heading text-xl font-bold text-ink">Chưa biết bắt đầu từ đâu?</h3>
                    <p class="mt-1 text-sm text-muted">
                        Tìm kiếm theo tên khóa học, lọc chủ đề, trình độ và mức học phí phù hợp với bạn.
                    </p>
                </div>
                <a
                    href="{{ route('catalog.index') }}"
                    class="btn btn-primary min-h-[46px] rounded-xl border-0 bg-brand px-6 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                >
                    Khám phá danh mục
                </a>
            </div>
        </div>
    </section>

    {{-- 3. Giá trị học tập --}}
    <section aria-labelledby="value-pillars-heading" class="bg-canvas pb-16 lg:pb-20">
        <div class="mx-auto w-full max-w-[1280px] px-4 sm:px-6 lg:px-8">
            <h2 id="value-pillars-heading" class="font-heading text-2xl font-bold tracking-tight text-ink sm:text-[28px] sm:leading-[38px]">
                Học có mục tiêu. Tiến bộ có thể nhìn thấy.
            </h2>

            <div class="mt-7 grid gap-5 md:grid-cols-3">
                <article class="rounded-2xl border border-line/70 bg-surface p-6">
                    <svg class="size-6 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m8 18-6-6 6-6M16 6l6 6-6 6M14 4l-4 16" />
                    </svg>
                    <h3 class="mt-4 font-heading text-lg font-bold text-ink">Thực hành ngay</h3>
                    <p class="mt-2 text-sm leading-6 text-muted">
                        Áp dụng kiến thức qua bài tập và dự án trong mỗi khóa học.
                    </p>
                </article>

                <article class="rounded-2xl border border-line/70 bg-surface p-6">
                    <svg class="size-6 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M12 7v5l3 2" />
                    </svg>
                    <h3 class="mt-4 font-heading text-lg font-bold text-ink">Học theo nhịp của bạn</h3>
                    <p class="mt-2 text-sm leading-6 text-muted">
                        Lưu tiến độ, quay lại đúng bài đang học và chủ động thời gian.
                    </p>
                </article>

                <article class="rounded-2xl border border-line/70 bg-surface p-6">
                    <svg class="size-6 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 5C8 2 4 3 2 4v15c3-1 7-1 10 1 3-2 7-2 10-1V4c-2-1-6-2-10 1Zm0 0v15" />
                    </svg>
                    <h3 class="mt-4 font-heading text-lg font-bold text-ink">Tài liệu luôn bên cạnh</h3>
                    <p class="mt-2 text-sm leading-6 text-muted">
                        Tài liệu và mã nguồn trong cùng không gian học tập.
                    </p>
                </article>
            </div>
        </div>
    </section>
@endsection
