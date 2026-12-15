<x-filament::section heading="Cây danh mục">
    @if ($branches === [])
        <p class="text-sm text-gray-600 dark:text-gray-400">Chưa có danh mục.</p>
    @else
        <div class="overflow-x-auto">
            @include('filament.resources.categories.category-tree-branches', ['branches' => $branches, 'nested' => false])
        </div>
    @endif
</x-filament::section>
