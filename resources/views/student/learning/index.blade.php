@php
    $user = auth('web')->user();
    $displayName = filled($user?->name) ? trim((string) $user->name) : 'bạn';
    $filter = $learning['filter'];
    $counts = $learning['counts'];
    $continueCourse = $learning['continue_course'];
    $courses = $learning['courses'];
@endphp

@extends('layouts.student', [
    'title' => 'Khóa học của tôi',
    'activeNav' => 'learning',
])

@section('content')
    <div class="mx-auto w-full max-w-[1280px] px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        {{-- Lời chào --}}
        <section class="mb-8">
            <h1 class="font-heading text-2xl leading-tight font-bold text-ink sm:text-3xl">
                Chào {{ $displayName }}, tiếp tục tiến bộ nhé.
            </h1>
            <p class="mt-2 text-sm text-muted">
                Một bài học hôm nay, một bước gần hơn đến mục tiêu.
            </p>
        </section>

        @if ($counts['total'] === 0)
            {{-- Empty state khi chưa đăng ký khóa học nào --}}
            <section class="rounded-2xl border border-line bg-surface px-6 py-14 text-center">
                <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-tint text-brand">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20" />
                    </svg>
                </div>
                <h2 class="mt-4 font-heading text-xl font-bold text-ink">Bạn chưa có khóa học nào</h2>
                <p class="mx-auto mt-2 max-w-md text-sm text-muted">
                    Khám phá danh mục khóa học của Learnova để bắt đầu hành trình học tập của bạn.
                </p>
                <a
                    href="{{ route('catalog.index') }}"
                    class="btn btn-primary mt-6 min-h-11 rounded-xl border-0 bg-brand px-6 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                >
                    Khám phá khóa học
                </a>
            </section>
        @else
            {{-- Thẻ Tiếp tục học gần nhất --}}
            @if ($filter === 'all' && $continueCourse !== null)
                <section aria-label="Tiếp tục học" class="mb-8 rounded-2xl border border-line bg-surface p-5 shadow-xs sm:p-6">
                    <div class="grid grid-cols-1 items-center gap-6 md:grid-cols-12">
                        <div class="md:col-span-4">
                            @if ($continueCourse['has_managed_thumbnail'])
                                <div class="overflow-hidden rounded-xl border border-line bg-canvas">
                                    <img
                                        src="{{ route('learning.courses.thumbnail', $continueCourse['course']) }}"
                                        alt="Ảnh khóa học {{ $continueCourse['title'] }}"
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
                                        <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-surface font-heading text-base font-bold text-brand">&lt;/&gt;</div>
                                        <div class="flex flex-1 flex-col gap-2">
                                            <div class="h-1.5 w-full rounded-full bg-white/85"></div>
                                            <div class="h-1.5 w-4/5 rounded-full bg-white/70"></div>
                                            <div class="h-1.5 w-3/5 rounded-full bg-white/40"></div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-col gap-3 md:col-span-8">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full bg-tint px-3 py-1 text-[11px] font-semibold tracking-wide text-brand uppercase">
                                    {{ $continueCourse['is_completed'] ? 'Đã hoàn thành' : 'Đang học' }}
                                </span>
                                @if ($continueCourse['is_unpublished'])
                                    <span class="inline-flex items-center rounded-full bg-canvas px-3 py-1 text-[11px] font-medium text-muted">
                                        Ngừng phát hành mới · Vẫn học trọn đời
                                    </span>
                                @endif
                            </div>

                            <h2 class="font-heading text-xl font-bold text-ink sm:text-2xl">
                                {{ $continueCourse['title'] }}
                            </h2>

                            @if ($continueCourse['resume_lesson_title'] !== null)
                                <p class="text-sm text-muted">
                                    Bài tiếp theo: <span class="font-medium text-ink">{{ $continueCourse['resume_lesson_title'] }}</span>
                                    @if ($continueCourse['resume_lesson_duration'] > 0)
                                        · {{ $continueCourse['resume_lesson_duration'] }} phút
                                    @endif
                                </p>
                            @endif

                            <x-learning.progress
                                :completed="$continueCourse['completed_lessons']"
                                :total="$continueCourse['total_lessons']"
                                :percent="$continueCourse['progress_percent']"
                                class="mt-1"
                            />

                            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                                <span class="text-xs text-muted">
                                    Giảng viên: {{ $continueCourse['instructor_name'] }}
                                </span>

                                <a
                                    href="{{ $continueCourse['resume_lesson_id'] !== null ? route('learning.lessons.show', [$continueCourse['course'], $continueCourse['resume_lesson_id']]) : route('learning.show', $continueCourse['course']) }}"
                                    class="btn btn-primary min-h-[46px] rounded-xl border-0 bg-brand px-6 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                                >
                                    Tiếp tục học
                                </a>
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            {{-- Tóm tắt chỉ số thật từ DB (không giả số liệu) --}}
            <section aria-label="Thống kê học tập" class="mb-8 grid grid-cols-1 gap-4 rounded-2xl border border-line bg-surface p-5 sm:grid-cols-3">
                <div class="flex flex-col gap-1">
                    <span class="font-heading text-2xl font-bold text-brand tabular-nums">{{ sprintf('%02d', $counts['total']) }}</span>
                    <span class="text-xs text-muted">Tổng khóa học đang sở hữu</span>
                </div>
                <div class="flex flex-col gap-1 border-t border-line pt-4 sm:border-t-0 sm:border-l sm:pt-0 sm:pl-5">
                    <span class="font-heading text-2xl font-bold text-brand tabular-nums">{{ sprintf('%02d', $counts['in_progress']) }}</span>
                    <span class="text-xs text-muted">Khóa học đang học</span>
                </div>
                <div class="flex flex-col gap-1 border-t border-line pt-4 sm:border-t-0 sm:border-l sm:pt-0 sm:pl-5">
                    <span class="font-heading text-2xl font-bold text-success tabular-nums">{{ sprintf('%02d', $counts['completed']) }}</span>
                    <span class="text-xs text-muted">Khóa học đã hoàn thành</span>
                </div>
            </section>

            {{-- Tiêu đề + Bộ lọc --}}
            <section aria-label="Danh sách khóa học của tôi">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-heading text-xl font-bold text-ink">Khóa học của tôi</h2>

                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            href="{{ route('learning.index') }}"
                            class="inline-flex min-h-9 items-center rounded-full px-4 text-xs font-semibold transition {{ $filter === 'all' ? 'bg-tint text-brand' : 'border border-line bg-surface text-muted hover:text-ink' }}"
                        >
                            Tất cả ({{ $counts['total'] }})
                        </a>
                        <a
                            href="{{ route('learning.index', ['status' => 'in_progress']) }}"
                            class="inline-flex min-h-9 items-center rounded-full px-4 text-xs font-semibold transition {{ $filter === 'in_progress' ? 'bg-tint text-brand' : 'border border-line bg-surface text-muted hover:text-ink' }}"
                        >
                            Đang học ({{ $counts['in_progress'] }})
                        </a>
                        <a
                            href="{{ route('learning.index', ['status' => 'completed']) }}"
                            class="inline-flex min-h-9 items-center rounded-full px-4 text-xs font-semibold transition {{ $filter === 'completed' ? 'bg-tint text-brand' : 'border border-line bg-surface text-muted hover:text-ink' }}"
                        >
                            Hoàn thành ({{ $counts['completed'] }})
                        </a>
                    </div>
                </div>

                @if ($courses === [])
                    <div class="rounded-2xl border border-line bg-surface px-6 py-10 text-center">
                        <p class="text-sm text-muted">Không có khóa học nào phù hợp với bộ lọc hiện tại.</p>
                        <a href="{{ route('learning.index') }}" class="mt-3 inline-block text-sm font-semibold text-brand hover:underline">
                            Xem tất cả khóa học của tôi
                        </a>
                    </div>
                @else
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($courses as $item)
                            <article class="flex flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-xs transition hover:border-brand/40">
                                @if ($item['has_managed_thumbnail'] && ! $item['is_blocked'])
                                    <img
                                        src="{{ route('learning.courses.thumbnail', $item['course']) }}"
                                        alt="Ảnh khóa học {{ $item['title'] }}"
                                        class="aspect-video w-full object-cover"
                                    >
                                @else
                                    <div class="flex aspect-video flex-col justify-between bg-[#151C38] p-4 text-white" aria-hidden="true">
                                        <div class="flex items-center justify-between text-[10px] font-semibold tracking-wider text-white/75 uppercase">
                                            <span>Learnova Lab</span>
                                            <span>&lt;/&gt;</span>
                                        </div>
                                        <div class="flex items-center gap-3">
                                            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface font-heading text-sm font-bold text-brand">&lt;/&gt;</div>
                                            <div class="flex flex-1 flex-col gap-1.5">
                                                <div class="h-1.5 w-full rounded-full bg-white/85"></div>
                                                <div class="h-1.5 w-3/4 rounded-full bg-white/60"></div>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <div class="flex flex-1 flex-col gap-3 p-4">
                                    <div class="flex-1">
                                        <h3 class="line-clamp-2 font-heading text-base leading-6 font-bold text-ink">
                                            {{ $item['title'] }}
                                        </h3>
                                        <p class="mt-1 text-xs text-muted">{{ $item['instructor_name'] }}</p>
                                    </div>

                                    <x-learning.progress
                                        :completed="$item['completed_lessons']"
                                        :total="$item['total_lessons']"
                                        :percent="$item['progress_percent']"
                                    />

                                    @if ($item['is_blocked'])
                                        <div role="alert" class="rounded-xl bg-danger-bg px-3 py-2 text-xs font-medium text-danger">
                                            Khóa học hiện đang bị tạm khóa.
                                        </div>
                                    @else
                                        <a
                                            href="{{ route('learning.show', $item['course']) }}"
                                            class="btn btn-primary min-h-11 w-full rounded-xl border-0 bg-brand text-xs font-semibold text-white shadow-none hover:bg-brand-hover"
                                        >
                                            Vào khóa học →
                                        </a>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection
