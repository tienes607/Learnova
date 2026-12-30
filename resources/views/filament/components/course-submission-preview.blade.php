<div class="space-y-3 text-start text-sm">
    <a href="{{ route('revisions.preview', $revision) }}" target="_blank" rel="noopener" class="font-semibold underline">Xem bài học và tài liệu</a>
    @include('filament.components.course-revision-comparison')
    <h3 class="font-semibold">Nội dung gửi duyệt · v{{ $version }}</h3>
    <div class="max-h-72 space-y-2 overflow-y-auto wrap-anywhere">
        @forelse ($sections as $section)
            <details class="rounded-lg border border-gray-200 p-3 dark:border-white/10" @if ($loop->first) open @endif>
                <summary class="cursor-pointer font-medium">{{ $section['title'] }}</summary>
                @forelse ($section['lessons'] as $lesson)
                    <div class="mt-3">
                        <p class="font-medium">{{ $lesson['order_index'] }}. {{ $lesson['title'] }}</p>
                        <p class="mt-1 whitespace-pre-line text-gray-600 dark:text-gray-300">{{ $lesson['content_summary'] }}</p>
                    </div>
                @empty
                    <p class="mt-2 text-danger-600 dark:text-danger-400">Chương này chưa có bài học nào.</p>
                @endforelse
            </details>
        @empty
            <p class="text-danger-600 dark:text-danger-400">Khóa học chưa có chương hoặc bài học nào.</p>
        @endforelse
    </div>
</div>
