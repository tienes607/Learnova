@extends('layouts.student', ['title' => $revision->title])

@section('content')
    <div class="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <header class="space-y-2">
            <p class="text-sm font-semibold text-brand">{{ $preview ? 'Xem trước để kiểm duyệt' : 'Nội dung khóa học' }} · Phiên bản {{ $revision->version_no }}</p>
            <h1 class="font-heading text-heading-2 wrap-anywhere">{{ $revision->title }}</h1>
            @if ($progress?->lessons->isNotEmpty())
                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 text-sm font-semibold">
                    <label for="course-progress">Tiến độ học tập</label>
                    <span class="text-brand">{{ $progress->summary() }}</span>
                </div>
                <progress id="course-progress" class="progress progress-primary w-full"
                    value="{{ $progress->completed }}" max="{{ $progress->lessons->count() }}"></progress>
            @endif
        </header>
        @forelse ($sections as $section)
            <section class="space-y-3 rounded-panel border border-line bg-surface p-4 sm:p-6">
                <h2 class="font-heading text-heading-3">Chương {{ $loop->iteration }} · {{ $section['title'] ?? '' }}</h2>
                <p class="text-sm text-muted">{{ $section['description'] ?? '' }}</p>
                @foreach ($section['lessons'] ?? [] as $lesson)
                    @php
                        $lessonId = (int) ($lesson['lesson_id'] ?? 0);
                        $entry = $progress?->lessons->get($lessonId);
                        $opened = session('completed_lesson') ? session('completed_lesson') === $lessonId : $loop->parent->first && $loop->first;
                    @endphp
                    <details @if ($lessonId) id="lesson-{{ $lessonId }}" @endif class="scroll-mt-24 border-t border-line pt-3" @if ($opened) open @endif>
                        <summary class="cursor-pointer py-2 font-semibold">
                            {{ $loop->iteration }}. {{ $lesson['title'] ?? '' }}
                            @if ($entry && $entry['completed_at'])
                                <span class="inline-flex rounded-pill bg-success-bg px-3 py-1 text-xs text-success">✓ Đã hoàn thành</span>
                            @endif
                        </summary>
                        <div class="space-y-4 py-3">
                            @if (filled($lesson['content'] ?? null))
                                <p class="leading-7 whitespace-pre-wrap wrap-anywhere">{{ $lesson['content'] }}</p>
                            @endif
                            @foreach ($lesson['assets'] ?? [] as $file)
                                @continue(empty($file['asset_id']))
                                @php($url = route('revisions.asset', [$revision, $file['asset_id']]))
                                @if ($file['kind'] === 'video')
                                    <video controls playsinline preload="none" class="aspect-video w-full rounded-xl bg-black" src="{{ $url }}"></video>
                                @elseif ($file['kind'] === 'document')
                                    <a class="block wrap-anywhere text-brand underline" href="{{ $url }}" target="_blank" rel="noopener">Tài liệu · {{ $file['original_name'] ?? 'Tệp đính kèm' }}</a>
                                @endif
                            @endforeach
                            @if ($entry && ! $entry['completed_at'])
                                <form method="POST" action="{{ route('courses.lessons.complete', [$revision->course_id, $lessonId]) }}">
                                    @csrf
                                    <button type="submit" class="learnova-primary">Đánh dấu hoàn thành</button>
                                </form>
                            @endif
                        </div>
                    </details>
                @endforeach
            </section>
        @empty
            <p>Phiên bản này chưa có bài học.</p>
        @endforelse
    </div>
@endsection
