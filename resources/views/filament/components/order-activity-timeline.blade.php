<ol class="max-h-96 overflow-y-auto px-1 text-sm">
    @foreach ($events as $event)
        <li class="relative flex gap-4 pb-5 last:pb-0">
            @unless ($loop->last)
                <span aria-hidden="true" class="absolute top-3 bottom-0 left-1.5 border-l border-gray-200 dark:border-white/15"></span>
            @endunless
            <span aria-hidden="true" @class([
                'mt-1 size-3 shrink-0 rounded-full',
                'bg-gray-400' => $event['color'] === 'gray',
                'bg-success-500' => $event['color'] === 'success',
                'bg-warning-500' => $event['color'] === 'warning',
                'bg-danger-500' => $event['color'] === 'danger',
            ])></span>
            <div class="min-w-0 space-y-0.5">
                <time class="block text-xs text-gray-500 tabular-nums dark:text-gray-400" datetime="{{ $event['at']->toIso8601String() }}">
                    {{ $event['at']->toImmutable()->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}
                </time>
                <p class="font-medium text-gray-950 dark:text-white">{{ $event['title'] }}</p>
                @if ($event['detail'])
                    <p class="wrap-anywhere text-gray-600 dark:text-gray-400">{{ $event['detail'] }}</p>
                @endif
            </div>
        </li>
    @endforeach
</ol>
