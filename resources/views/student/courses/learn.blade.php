@extends('layouts.student', ['title' => $revision->title])

@section('content')
    <div class="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <header class="space-y-2">
            <p class="text-sm font-semibold text-brand">{{ $preview ? 'Xem trước để kiểm duyệt' : 'Nội dung khóa học' }} · Phiên bản {{ $revision->version_no }}</p>
            <h1 class="font-heading text-heading-2 wrap-anywhere">{{ $revision->title }}</h1>
        </header>
        @forelse ($sections as $section)
            <section class="space-y-3 rounded-panel border border-line bg-surface p-4 sm:p-6">
                <h2 class="font-heading text-heading-3">Chương {{ $loop->iteration }} · {{ $section['title'] ?? '' }}</h2>
                <p class="text-sm text-muted">{{ $section['description'] ?? '' }}</p>
                @foreach ($section['lessons'] ?? [] as $lesson)
                    <details class="border-t border-line pt-3" @if ($loop->parent->first && $loop->first) open @endif>
                        <summary class="cursor-pointer py-2 font-semibold">{{ $loop->iteration }}. {{ $lesson['title'] ?? '' }}</summary>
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
                        </div>
                    </details>
                @endforeach
            </section>
        @empty
            <p>Phiên bản này chưa có bài học.</p>
        @endforelse
    </div>
@endsection
