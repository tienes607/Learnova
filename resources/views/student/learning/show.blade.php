@php
    $course = $workspace['course'];
    $revision = $workspace['revision'];
    $courseTitle = $workspace['course_title'];
    $sections = $workspace['sections'];
    $currentLesson = $workspace['current_lesson'];
    $previousLesson = $workspace['previous_lesson'];
    $nextLesson = $workspace['next_lesson'];
    $documents = $workspace['documents'];
    $videoSource = $workspace['video_source'];
    $videoError = $workspace['video_error'];
    $progress = $workspace['progress'];
    $currentProgress = $workspace['current_progress'];

    $formatBytes = static function (int $bytes): string {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.').' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return $bytes.' B';
    };

    $lessonCode = $currentLesson !== null
        ? sprintf('%02d.%02d', $currentLesson['section_number'], $currentLesson['lesson_number'])
        : null;
@endphp

@extends('layouts.student', [
    'title' => ($currentLesson !== null ? $currentLesson['title'].' · ' : '').$courseTitle,
    'activeNav' => 'learning',
])

@section('content')
    <div class="mx-auto w-full max-w-[1280px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        {{-- Breadcrumb --}}
        <nav aria-label="Điều hướng đường dẫn" class="mb-5 flex flex-wrap items-center gap-2 text-xs text-muted">
            <a href="{{ route('learning.index') }}" class="font-medium transition hover:text-brand">Khóa học của tôi</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('learning.show', $course) }}" class="max-w-[240px] truncate font-medium transition hover:text-brand sm:max-w-md">
                {{ $courseTitle }}
            </a>
            @if ($currentLesson !== null)
                <span aria-hidden="true">/</span>
                <span class="font-medium text-ink">Chương {{ sprintf('%02d', $currentLesson['section_number']) }}</span>
            @endif
        </nav>

        {{-- Flash status / error --}}
        @if (session('status'))
            <div role="status" class="mb-5 rounded-xl border border-success/25 bg-success-bg px-4 py-3 text-sm font-medium text-success">
                {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div role="alert" class="mb-5 rounded-xl border border-danger/25 bg-danger-bg px-4 py-3 text-sm font-medium text-danger">
                {{ session('error') }}
            </div>
        @endif

        {{-- Cảnh báo Stale Revision (409 Conflict) --}}
        <div
            data-stale-revision-banner
            role="alert"
            tabindex="-1"
            class="mb-5 hidden flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950"
        >
            <p data-stale-revision-message class="font-medium">
                Nội dung khóa học vừa được cập nhật lên phiên bản mới. Vui lòng tải lại trang để đồng bộ bài học và tiếp tục lưu tiến độ.
            </p>
            <a
                href="{{ url()->current() }}"
                class="btn btn-sm min-h-9 rounded-lg border-0 bg-brand px-4 text-xs font-semibold text-white hover:bg-brand-hover"
            >
                Tải lại trang
            </a>
        </div>

        {{-- Thông báo khóa học đã ngừng phát hành mới nhưng vẫn duy trì quyền học trọn đời --}}
        @if ($workspace['is_unpublished'])
            <div role="status" class="mb-5 rounded-xl border border-line bg-surface px-4 py-3 text-xs text-muted">
                Khóa học này đã ngừng nhận đăng ký mới, nhưng bạn vẫn giữ đầy đủ quyền học trọn đời đối với phiên bản nội dung đã xuất bản.
            </div>
        @endif

        @if ($currentLesson === null)
            {{-- Empty state khi khóa học chưa có bài học nào trong snapshot --}}
            <section class="rounded-2xl border border-line bg-surface px-6 py-14 text-center">
                <h1 class="font-heading text-xl font-bold text-ink">{{ $courseTitle }}</h1>
                <p class="mx-auto mt-2 max-w-md text-sm text-muted">
                    Khóa học này hiện chưa có bài học nào trong phiên bản xuất bản. Vui lòng quay lại sau.
                </p>
                <a
                    href="{{ route('learning.index') }}"
                    class="btn btn-primary mt-6 min-h-11 rounded-xl border-0 bg-brand px-6 text-sm font-semibold text-white shadow-none hover:bg-brand-hover"
                >
                    Quay về Khóa học của tôi
                </a>
            </section>
        @else
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start">
                {{-- CỘT TRÁI: Trình phát video, Tiêu đề, Hành động, Tab Tổng quan / Tài liệu --}}
                <div class="flex flex-col gap-6 lg:col-span-8">
                    @php
                        $requiresVideoWatch = (bool) ($workspace['requires_video_watch'] ?? false) && ! $currentProgress['is_completed'];
                        $watchThreshold = (float) ($workspace['video_completion_threshold'] ?? 0.9);
                        $watchThresholdPercent = (int) round($watchThreshold * 100);
                    @endphp

                    @if ($currentLesson['media_type'] === 'video')
                        <x-learning.video-player
                            :video-source="$videoSource"
                            :video-error="$videoError"
                            :lesson-title="$currentLesson['title']"
                            :revision-id="$revision->id"
                            :initial-position="$currentProgress['last_position_seconds']"
                            :heartbeat-seconds="$workspace['heartbeat_seconds']"
                            :progress-url="route('learning.lessons.progress', [$course, $currentLesson['lesson_id']])"
                            :media-url="route('learning.lessons.media-url', [$course, $currentLesson['lesson_id']])"
                            :is-completed="$currentProgress['is_completed']"
                            :watch-threshold="$watchThreshold"
                        />
                    @else
                        <div class="rounded-2xl border border-line bg-surface p-6 sm:p-8">
                            <span class="inline-flex items-center rounded-full bg-tint px-3 py-1 text-xs font-semibold text-brand">
                                Bài học văn bản
                            </span>
                            <h2 class="mt-3 font-heading text-xl font-bold text-ink">
                                {{ $lessonCode }} · {{ $currentLesson['title'] }}
                            </h2>
                            @if (filled($currentLesson['content']))
                                <div class="mt-4 whitespace-pre-line text-sm leading-7 text-ink">
                                    {{ $currentLesson['content'] }}
                                </div>
                            @else
                                <p class="mt-4 text-sm text-muted">Bài học này chưa có nội dung mô tả chi tiết.</p>
                            @endif
                        </div>
                    @endif

                    {{-- Tiêu đề bài học + Nút hoàn thành bài học --}}
                    <div class="flex flex-col gap-4 border-b border-line pb-5 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0 flex-1">
                            <h1 class="font-heading text-2xl leading-tight font-bold text-ink">
                                {{ $lessonCode }} · {{ $currentLesson['title'] }}
                            </h1>
                            <p class="mt-1.5 text-sm text-muted">
                                {{ $courseTitle }} · {{ $workspace['instructor_name'] }}
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-col items-stretch gap-2 sm:items-end">
                            <form
                                method="POST"
                                action="{{ route('learning.lessons.complete', [$course, $currentLesson['lesson_id']]) }}"
                                data-learnova-complete-form
                                data-requires-video-watch="{{ $requiresVideoWatch ? 'true' : 'false' }}"
                                data-watch-threshold="{{ $watchThreshold }}"
                                data-is-completed="{{ $currentProgress['is_completed'] ? 'true' : 'false' }}"
                            >
                                @csrf
                                <input type="hidden" name="revision_id" value="{{ $revision->id }}">
                                <input type="hidden" name="watched_seconds" value="{{ $currentProgress['last_position_seconds'] }}" data-complete-watched-seconds>
                                <input type="hidden" name="duration_seconds" value="" data-complete-duration-seconds>
                                <input type="hidden" name="video_ended" value="0" data-complete-video-ended>

                                @if ($currentProgress['is_completed'])
                                    <button
                                        type="submit"
                                        disabled
                                        data-complete-button
                                        class="inline-flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl border border-success/30 bg-success-bg px-5 text-sm font-semibold text-success sm:w-auto"
                                    >
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M20 6 9 17l-5-5" />
                                        </svg>
                                        <span>Đã hoàn thành</span>
                                    </button>
                                @elseif ($requiresVideoWatch)
                                    <button
                                        type="submit"
                                        disabled
                                        data-complete-button
                                        aria-describedby="lesson-watch-requirement"
                                        class="btn min-h-[46px] w-full cursor-not-allowed rounded-xl border border-line bg-canvas px-5 text-sm font-semibold text-muted shadow-none disabled:border-line disabled:bg-canvas disabled:text-muted sm:w-auto"
                                    >
                                        Hoàn thành bài học
                                    </button>
                                @else
                                    <button
                                        type="submit"
                                        data-complete-button
                                        class="btn btn-primary min-h-[46px] w-full rounded-xl border-0 bg-brand px-5 text-sm font-semibold text-white shadow-none hover:bg-brand-hover sm:w-auto"
                                    >
                                        Hoàn thành bài học
                                    </button>
                                @endif
                            </form>

                            @if ($requiresVideoWatch)
                                <p
                                    id="lesson-watch-requirement"
                                    data-complete-requirement
                                    aria-live="polite"
                                    class="text-xs font-medium text-muted sm:text-right"
                                >
                                    Xem tối thiểu {{ $watchThresholdPercent }}% video để hoàn thành (<span data-complete-watch-percent class="tabular-nums">0%</span>)
                                </p>
                            @endif

                            @if ($errors->has('watched_seconds'))
                                <p data-complete-feedback role="alert" class="text-xs font-medium text-danger sm:text-right">
                                    {{ $errors->first('watched_seconds') }}
                                </p>
                            @else
                                <p data-complete-feedback role="alert" class="hidden text-xs font-medium text-danger sm:text-right"></p>
                            @endif
                        </div>
                    </div>

                    {{-- Nút chuyển bài trước / bài tiếp theo --}}
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        @if ($previousLesson !== null)
                            <a
                                href="{{ route('learning.lessons.show', [$course, $previousLesson['lesson_id']]) }}"
                                class="btn min-h-11 rounded-xl border border-line bg-surface px-4 text-sm font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                            >
                                ← Bài trước
                            </a>
                        @else
                            <span aria-disabled="true" class="inline-flex min-h-11 cursor-not-allowed items-center rounded-xl border border-line/70 bg-canvas px-4 text-sm font-medium text-muted">
                                ← Bài trước
                            </span>
                        @endif

                        @if ($nextLesson !== null)
                            <a
                                href="{{ route('learning.lessons.show', [$course, $nextLesson['lesson_id']]) }}"
                                class="btn min-h-11 rounded-xl border border-line bg-surface px-4 text-sm font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                            >
                                Bài tiếp theo →
                            </a>
                        @else
                            <span aria-disabled="true" class="inline-flex min-h-11 cursor-not-allowed items-center rounded-xl border border-line/70 bg-canvas px-4 text-sm font-medium text-muted">
                                Đã đến bài cuối
                            </span>
                        @endif
                    </div>

                    {{-- Tab Tổng quan & Tài liệu (đúng phạm vi MVP — không có Hỏi đáp / Ghi chú) --}}
                    <section data-learning-tabs aria-label="Thông tin bài học" class="flex flex-col gap-5">
                        <div role="tablist" class="flex items-center gap-6 border-b border-line">
                            <button
                                type="button"
                                role="tab"
                                aria-selected="true"
                                data-tab-target="overview"
                                class="min-h-11 border-b-2 border-brand pb-2.5 text-sm font-semibold text-brand transition"
                            >
                                Tổng quan
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected="false"
                                data-tab-target="documents"
                                class="min-h-11 border-b-2 border-transparent pb-2.5 text-sm font-semibold text-muted transition hover:text-ink"
                            >
                                Tài liệu ({{ count($documents) }})
                            </button>
                        </div>

                        {{-- Panel Tổng quan --}}
                        <div data-tab-panel="overview" class="flex flex-col gap-4">
                            <h2 class="font-heading text-lg font-bold text-ink">Bạn sẽ học gì trong bài này?</h2>

                            @if (filled($currentLesson['content']))
                                <div class="rounded-2xl border border-line bg-surface p-5 whitespace-pre-line text-sm leading-7 text-ink">
                                    {{ $currentLesson['content'] }}
                                </div>
                            @else
                                <p class="text-sm leading-6 text-muted">
                                    Bài học thuộc chương {{ $currentLesson['section_title'] }}. Sau khi xem xong nội dung, hãy bấm <strong>Hoàn thành bài học</strong> để cập nhật tiến độ khóa học của bạn.
                                </p>
                            @endif

                            {{-- Tài liệu nổi bật ngay dưới phần tổng quan nếu có --}}
                            @if ($documents !== [])
                                <div class="flex flex-col gap-3 pt-2">
                                    @foreach ($documents as $doc)
                                        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-4">
                                            <div class="flex min-w-0 items-center gap-3.5">
                                                <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-tint text-brand">
                                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                                        <polyline points="7 10 12 15 17 10" />
                                                        <line x1="12" x2="12" y1="15" y2="3" />
                                                    </svg>
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-semibold text-ink">{{ $doc['original_name'] }}</p>
                                                    <p class="text-xs text-muted">PDF · {{ $formatBytes($doc['size_bytes']) }}</p>
                                                </div>
                                            </div>

                                            @if ($doc['is_downloadable'])
                                                <a
                                                    href="{{ route('learning.lessons.documents.show', [$course, $currentLesson['lesson_id'], $doc['asset_id']]) }}"
                                                    class="btn btn-sm min-h-10 rounded-xl border border-line bg-surface px-4 text-xs font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                                                >
                                                    Tải xuống
                                                </a>
                                            @else
                                                <span class="rounded-full bg-canvas px-3 py-1 text-xs font-medium text-muted">
                                                    Tài liệu mẫu không khả dụng
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        {{-- Panel Tài liệu --}}
                        <div data-tab-panel="documents" class="hidden flex-col gap-3">
                            @if ($documents === [])
                                <div class="rounded-2xl border border-line bg-surface px-5 py-8 text-center">
                                    <p class="text-sm text-muted">Bài học này không có tài liệu PDF đính kèm.</p>
                                </div>
                            @else
                                @foreach ($documents as $doc)
                                    <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-4">
                                        <div class="flex min-w-0 items-center gap-3.5">
                                            <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-tint text-brand">
                                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                    <polyline points="14 2 14 8 20 8" />
                                                </svg>
                                            </span>
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-ink">{{ $doc['original_name'] }}</p>
                                                <p class="text-xs text-muted">PDF · {{ $formatBytes($doc['size_bytes']) }}</p>
                                            </div>
                                        </div>

                                        @if ($doc['is_downloadable'])
                                            <div class="flex items-center gap-2">
                                                <a
                                                    href="{{ route('learning.lessons.documents.show', [$course, $currentLesson['lesson_id'], $doc['asset_id'], 'disposition' => 'inline']) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="btn btn-sm min-h-10 rounded-xl border border-line bg-surface px-4 text-xs font-semibold text-ink shadow-none hover:bg-canvas"
                                                >
                                                    Xem PDF
                                                </a>
                                                <a
                                                    href="{{ route('learning.lessons.documents.show', [$course, $currentLesson['lesson_id'], $doc['asset_id']]) }}"
                                                    class="btn btn-sm min-h-10 rounded-xl border-0 bg-brand px-4 text-xs font-semibold text-white shadow-none hover:bg-brand-hover"
                                                >
                                                    Tải xuống
                                                </a>
                                            </div>
                                        @else
                                            <span class="rounded-full bg-canvas px-3 py-1 text-xs font-medium text-muted">
                                                Tài liệu mẫu không khả dụng
                                            </span>
                                        @endif
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </section>
                </div>

                {{-- CỘT PHẢI: Danh sách chương & bài học + Thanh tiến độ khóa học --}}
                <aside aria-label="Nội dung khóa học" class="rounded-2xl border border-line bg-surface p-5 lg:sticky lg:top-24 lg:col-span-4">
                    <h2 class="font-heading text-lg font-bold text-ink">Nội dung khóa học</h2>

                    <x-learning.progress
                        :completed="$progress['completed_lessons']"
                        :total="$progress['total_lessons']"
                        :percent="$progress['progress_percent']"
                        class="mt-3 border-b border-line pb-4"
                    />

                    <div class="mt-4 flex max-h-[68vh] flex-col gap-4 overflow-y-auto pr-1">
                        @foreach ($sections as $section)
                            <details @if ($section['has_current'] || $loop->first) open @endif class="group">
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-2 py-2 text-sm font-bold text-ink hover:bg-canvas">
                                    <span class="min-w-0">
                                        {{ sprintf('%02d', $section['section_number']) }} {{ $section['title'] }}
                                    </span>
                                    <span class="shrink-0 text-xs font-medium text-muted tabular-nums">
                                        <span data-section-completed-count>{{ $section['completed_count'] }}</span>/{{ $section['total_count'] }}
                                    </span>
                                </summary>

                                <ul class="mt-1.5 flex flex-col gap-1">
                                    @foreach ($section['lessons'] as $lesson)
                                        <li data-syllabus-lesson-id="{{ $lesson['lesson_id'] }}" data-lesson-completed="{{ $lesson['is_completed'] ? 'true' : 'false' }}">
                                            <a
                                                href="{{ route('learning.lessons.show', [$course, $lesson['lesson_id']]) }}"
                                                @if ($lesson['is_current']) aria-current="page" @endif
                                                class="flex items-start gap-3 rounded-xl px-3 py-2.5 text-sm transition {{ $lesson['is_current'] ? 'bg-tint text-brand font-semibold' : 'text-ink hover:bg-canvas' }}"
                                            >
                                                <span
                                                    data-syllabus-lesson-icon
                                                    class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center {{ $lesson['is_completed'] ? 'text-success' : ($lesson['is_current'] ? 'text-brand' : 'text-muted') }}"
                                                >
                                                    @if ($lesson['is_completed'])
                                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M20 6 9 17l-5-5" />
                                                        </svg>
                                                    @elseif ($lesson['media_type'] === 'video')
                                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <polygon points="6 4 20 12 6 20 6 4" />
                                                        </svg>
                                                    @else
                                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                            <polyline points="14 2 14 8 20 8" />
                                                        </svg>
                                                    @endif
                                                </span>

                                                <span class="min-w-0 flex-1">
                                                    <span class="block leading-5">{{ $lesson['title'] }}</span>
                                                    <span class="mt-0.5 block text-xs font-normal text-muted tabular-nums">
                                                        {{ $lesson['duration'] > 0 ? $lesson['duration'].' phút' : ($lesson['media_type'] === 'video' ? 'Video' : 'Bài đọc') }}
                                                    </span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endforeach
                    </div>
                </aside>
            </div>
        @endif
    </div>
@endsection
