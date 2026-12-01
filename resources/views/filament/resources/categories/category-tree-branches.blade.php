<ul role="list" @class([
    'min-w-48 space-y-1',
    'ms-3 border-s border-gray-200 ps-2 dark:border-gray-700' => $nested,
])>
    @foreach ($branches as $branch)
        @php
            $category = $branch['category'];
            $hasChildren = $branch['children'] !== [];
            $labelTag = $hasChildren ? 'summary' : 'div';
        @endphp

        <li id="category-tree-{{ $category->getKey() }}" class="relative">
            @if ($hasChildren)
                <details open wire:ignore.self class="[&[open]>summary>svg]:rotate-90">
            @endif

            <{{ $labelTag }} @class([
                'flex min-h-12 items-center gap-2 rounded-lg py-2 ps-2 pe-12',
                'cursor-pointer list-none hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-600 focus-visible:-outline-offset-2 dark:hover:bg-white/5 [&::-webkit-details-marker]:hidden' => $hasChildren,
            ])>
                <x-filament::icon
                    :icon="$hasChildren ? 'heroicon-m-chevron-right' : 'heroicon-m-tag'"
                    class="size-4 shrink-0 text-gray-500 dark:text-gray-400"
                />

                <span class="min-w-0">
                    <span class="block wrap-anywhere font-medium">{{ $category->name }}</span>
                    @if (filled($category->description))
                        <span class="block wrap-anywhere text-sm text-gray-600 dark:text-gray-400">{{ $category->description }}</span>
                    @endif
                </span>

                <span class="ms-auto text-end text-xs text-gray-600 tabular-nums dark:text-gray-400">
                    {{ $category->courses_count }} khóa học
                </span>
            </{{ $labelTag }}>

            @if ($hasChildren)
                    @include('filament.resources.categories.category-tree-branches', ['branches' => $branch['children'], 'nested' => true])
                </details>
            @endif

            <div class="absolute end-2 top-2 flex items-center gap-1">
                @foreach ($recordActions as $recordAction)
                    @php($action = $recordAction->getClone()->record($category))

                    @if ($action->isVisible())
                        {{ $action }}
                    @endif
                @endforeach
            </div>
        </li>
    @endforeach
</ul>
