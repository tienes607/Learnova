@extends('layouts.student', ['title' => 'Thông báo', 'activeNav' => 'notifications'])

@section('content')
    <section aria-labelledby="inbox-title" class="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-12">
        <x-navigation.breadcrumbs :items="[
            ['label' => 'Trang chủ', 'route' => 'home'],
            ['label' => 'Thông báo'],
        ]" />
        <h1 id="inbox-title" class="font-heading text-heading-2 sm:text-heading-1">Thông báo</h1>

        <ul class="divide-y divide-line overflow-hidden rounded-panel border border-line bg-surface">
            @forelse ($notifications as $notice)
                <li @class(['flex flex-col items-start gap-3 p-5 sm:flex-row sm:justify-between sm:gap-5', 'bg-tint' => $notice->unread()])>
                    <div class="min-w-0 space-y-1 wrap-anywhere">
                        <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
                            @if ($notice->unread())
                                <span class="inline-flex items-center gap-1.5 font-semibold text-brand">
                                    <span class="size-2 rounded-full bg-brand" aria-hidden="true"></span>Chưa đọc
                                </span>
                            @endif
                            <time datetime="{{ $notice->created_at?->toIso8601String() }}">
                                {{ $notice->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            </time>
                        </div>
                        <h2 class="font-semibold text-ink">{{ $notice->data['title'] ?? $notice->data['course_title'] ?? 'Learnova' }}</h2>
                        <p class="whitespace-pre-line text-sm text-muted">{{ $notice->data['message'] ?? $notice->data['body'] ?? '' }}</p>
                    </div>
                    @if ($notice->unread())
                        <form method="POST" action="{{ route('notifications.read', $notice->id) }}" class="shrink-0">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="min-h-11 rounded-lg border border-line bg-surface px-3 text-sm font-semibold text-brand hover:border-brand focus-visible:outline-2 focus-visible:outline-brand">
                                Đánh dấu đã đọc
                            </button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="px-5 py-12 text-center text-muted">{{ $notifications->onFirstPage() ? 'Bạn chưa có thông báo nào.' : 'Trang này không có thông báo.' }}</li>
            @endforelse
        </ul>
        @if ($notifications->hasPages())
            <nav aria-label="Phân trang thông báo" class="flex items-center justify-between gap-3 text-sm">
                @if ($notifications->previousPageUrl())
                    <a href="{{ $notifications->previousPageUrl() }}" rel="prev" class="py-3 font-semibold text-brand">Trang trước</a>
                @endif
                <span aria-current="page">Trang {{ $notifications->currentPage() }}</span>
                @if ($notifications->nextPageUrl())
                    <a href="{{ $notifications->nextPageUrl() }}" rel="next" class="py-3 font-semibold text-brand">Trang sau</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
