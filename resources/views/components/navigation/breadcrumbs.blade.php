@props([
    'items' => [],
    'compact' => false,
])

@php
    $normalizedItems = collect($items)
        ->filter(fn ($item): bool => is_array($item) && filled($item['label'] ?? null))
        ->values();

    if ($normalizedItems->isEmpty()) {
        $normalizedItems = collect([
            ['label' => 'Không gian giảng viên'],
        ]);
    }
@endphp

<nav aria-label="Đường dẫn" {{ $attributes->class(['min-w-0']) }}>
    <ol class="flex items-center gap-1.5 text-sm leading-5 text-muted {{ $compact ? 'min-w-0' : 'flex-wrap' }}">
        @foreach ($normalizedItems as $index => $item)
            @php
                $isLast = $index === $normalizedItems->count() - 1;
                $routeName = $item['route'] ?? null;
                $routeParams = $item['params'] ?? [];
                $href = $item['url'] ?? (is_string($routeName) && \Illuminate\Support\Facades\Route::has($routeName)
                    ? route($routeName, $routeParams)
                    : null);
            @endphp

            @if ($index > 0)
                <li aria-hidden="true" class="select-none text-muted/60 {{ $compact ? 'hidden sm:block' : '' }}">/</li>
            @endif

            <li class="{{ $compact && ! $isLast ? 'hidden shrink-0 sm:block' : 'min-w-0' }}">
                @if (! $isLast && filled($href))
                    <a
                        href="{{ $href }}"
                        class="inline-flex min-h-8 items-center rounded-md px-1 text-muted transition-colors hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        {{ $item['label'] }}
                    </a>
                @else
                    <span
                        @if ($isLast) aria-current="page" @endif
                        class="block truncate px-1 py-1.5 {{ $isLast ? 'font-medium text-ink' : 'text-muted' }}"
                    >
                        {{ $item['label'] }}
                    </span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
