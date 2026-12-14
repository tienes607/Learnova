@extends('layouts.instructor', [
    'title' => 'Xem trước nội dung đã tải',
    'heading' => 'Xem trước nội dung đã tải',
    'activeNav' => 'courses',
    'breadcrumbs' => [
        ['label' => 'Không gian giảng viên'],
        ['label' => 'Nội dung & bài học', 'href' => route('instructor.courses.curriculum', $course)],
        ['label' => 'Xem trước nội dung đã tải'],
    ],
])

@php
    $formatBytes = static function (int $bytes): string {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.').' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return $bytes.' B';
    };
@endphp

@section('content')
    <div class="flex flex-col gap-6">
        {{-- Khung xem trước Video (chỉ chủ sở hữu khóa học) --}}
        <section aria-label="Xem trước video bài giảng" class="rounded-panel border border-line bg-surface p-5 sm:p-6">
            @if ($videoAsset !== null)
                <div class="overflow-hidden rounded-xl bg-[#151C38]">
                    <video
                        controls
                        controlsList="nodownload"
                        preload="metadata"
                        class="aspect-video w-full bg-[#151C38]"
                    >
                        <source
                            src="{{ $videoPreviewUrl ?? route('instructor.courses.lessons.assets.show', [$course, $lesson, $videoAsset]) }}"
                            type="{{ $videoAsset->mime_type }}"
                        >
                        Trình duyệt của bạn không hỗ trợ phát video trực tiếp.
                    </video>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center rounded-full bg-canvas px-3 py-1 text-xs font-medium text-muted">
                        Tải lên thành công
                    </span>
                    <p class="text-xs leading-5 text-muted">
                        {{ $videoAsset->original_name }} · {{ $formatBytes($videoAsset->size_bytes) }} · Lưu trữ riêng tư
                    </p>
                </div>
            @else
                <div class="flex min-h-48 flex-col items-center justify-center rounded-xl bg-[#151C38] px-6 py-12 text-center text-white">
                    <h2 class="font-heading text-lg font-semibold">{{ $lesson->title }}</h2>
                    <p class="mt-2 text-xs text-white/75">Bài học này hiện chưa có tệp video đính kèm.</p>
                </div>
            @endif

            <div class="mt-5">
                <a
                    href="{{ route('instructor.courses.lessons.edit', [$course, $lesson]) }}"
                    class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                >
                    Quay lại bài học
                </a>
            </div>
        </section>

        {{-- Khung Tài liệu đính kèm (PDF private) --}}
        <section aria-label="Tài liệu đính kèm" class="rounded-panel border border-line bg-surface p-5 sm:p-6">
            <h2 class="font-heading text-[17px] leading-[26px] font-bold text-ink">Tài liệu đính kèm</h2>

            @if ($documentAsset !== null)
                <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs leading-5 text-ink">
                        {{ $documentAsset->original_name }} · {{ $formatBytes($documentAsset->size_bytes) }}
                    </p>
                    <a
                        href="{{ route('instructor.courses.lessons.assets.show', [$course, $lesson, $documentAsset]) }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-sm min-h-10 rounded-lg border border-line bg-surface px-4 text-xs font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Mở tệp PDF
                    </a>
                </div>

                <p class="mt-4 text-xs font-semibold text-ink">Bản xem trước tài liệu</p>
                <div class="mt-2 overflow-hidden rounded-xl border border-line bg-canvas">
                    <iframe
                        src="{{ route('instructor.courses.lessons.assets.show', [$course, $lesson, $documentAsset]) }}"
                        title="Bản xem trước {{ $documentAsset->original_name }}"
                        class="h-[460px] w-full bg-surface"
                    ></iframe>
                </div>
            @else
                <p class="mt-2 text-xs leading-5 text-muted">Bài học này hiện chưa có tài liệu PDF đính kèm.</p>
            @endif
        </section>
    </div>
@endsection
