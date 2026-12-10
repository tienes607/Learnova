@extends('layouts.instructor', [
    'title' => $title,
    'heading' => $heading,
    'activeNav' => $activeNav,
])

@if (filled($actionLabel) && filled($actionRoute) && \Illuminate\Support\Facades\Route::has($actionRoute))
    @section('page-actions')
        <a href="{{ route($actionRoute) }}" class="learnova-primary">{{ $actionLabel }}</a>
    @endsection
@endif

@section('content')
    <section class="flex min-h-72 flex-col items-center justify-center rounded-panel border border-dashed border-line bg-surface px-6 py-12 text-center">
        <div class="inline-flex size-12 items-center justify-center rounded-xl bg-tint text-brand" aria-hidden="true">
            <svg class="size-6" viewBox="0 0 24 24" fill="none">
                <path d="M12 8V12L14.5 14.5M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </div>
        <h2 class="mt-4 font-heading text-heading-3 text-ink">Chưa có nội dung</h2>
        <p class="mt-2 max-w-md text-sm leading-6 text-muted">{{ $description }}</p>
    </section>
@endsection
