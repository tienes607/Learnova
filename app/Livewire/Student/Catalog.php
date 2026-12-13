<?php

namespace App\Livewire\Student;

use App\Services\PublicCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Catalog extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $q = '';

    /** @var list<int|string> */
    #[Url(except: [])]
    public array $categories = [];

    /** @var list<string> */
    #[Url(except: [])]
    public array $levels = [];

    #[Url(except: 'all')]
    public string $price = 'all';

    #[Url(except: '')]
    public string $minRating = '';

    #[Url(except: 'popular')]
    public string $sort = 'popular';

    public bool $showMobileFilters = false;

    public function mount(): void
    {
        $singleCategory = request()->query('category');
        if (is_numeric($singleCategory) && $this->categories === []) {
            $this->categories = [(int) $singleCategory];
        }

        $this->sanitizeFilters();
    }

    public function updatedQ(): void
    {
        $this->q = mb_substr(trim($this->q), 0, 100);
        $this->resetPage();
    }

    public function updatedCategories(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedLevels(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedPrice(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedMinRating(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function removeCategory(int $categoryId): void
    {
        $this->categories = array_values(array_filter(
            $this->normalizedCategoryIds(),
            fn (int $id): bool => $id !== $categoryId,
        ));
        $this->resetPage();
    }

    public function removeLevel(string $level): void
    {
        $this->levels = array_values(array_filter(
            $this->normalizedLevels(),
            fn (string $item): bool => $item !== $level,
        ));
        $this->resetPage();
    }

    public function clearPrice(): void
    {
        $this->price = 'all';
        $this->resetPage();
    }

    public function clearMinRating(): void
    {
        $this->minRating = '';
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->q = '';
        $this->resetPage();
    }

    public function clearAllFilters(): void
    {
        $this->q = '';
        $this->categories = [];
        $this->levels = [];
        $this->price = 'all';
        $this->minRating = '';
        $this->showMobileFilters = false;
        $this->resetPage();
    }

    public function toggleMobileFilters(): void
    {
        $this->showMobileFilters = ! $this->showMobileFilters;
    }

    public function render(PublicCatalogService $catalogService): View
    {
        $this->sanitizeFilters();

        $allCategories = $catalogService->catalogCategories();
        $validCategoryIds = $allCategories->pluck('id')->map(fn ($id): int => (int) $id)->flip()->all();

        $selectedCategoryIds = array_values(array_filter(
            $this->normalizedCategoryIds(),
            fn (int $id): bool => isset($validCategoryIds[$id]),
        ));
        $selectedLevels = $this->normalizedLevels();
        $trimmedQuery = trim($this->q);

        $courses = $catalogService->paginateCatalog([
            'q' => $trimmedQuery !== '' ? $trimmedQuery : null,
            'categories' => $selectedCategoryIds,
            'levels' => $selectedLevels,
            'price' => $this->price,
            'min_rating' => $this->minRating !== '' ? (float) $this->minRating : null,
            'sort' => $this->sort,
        ]);

        $activeFilterCount = count($selectedCategoryIds)
            + count($selectedLevels)
            + ($this->price !== 'all' ? 1 : 0)
            + ($this->minRating !== '' ? 1 : 0);

        return view('livewire.student.catalog', [
            'courses' => $courses,
            'allCategories' => $allCategories,
            'selectedCategoryIds' => $selectedCategoryIds,
            'selectedCategories' => $allCategories->whereIn('id', $selectedCategoryIds)->values(),
            'selectedLevels' => $selectedLevels,
            'activeFilterCount' => $activeFilterCount,
            'hasAnyFilter' => $activeFilterCount > 0 || $trimmedQuery !== '',
        ]);
    }

    private function sanitizeFilters(): void
    {
        $this->q = mb_substr(trim($this->q), 0, 100);
        $this->categories = $this->normalizedCategoryIds();
        $this->levels = $this->normalizedLevels();

        if (! in_array($this->price, PublicCatalogService::PRICE_FILTERS, true)) {
            $this->price = 'all';
        }

        if (! in_array($this->minRating, PublicCatalogService::RATING_FILTERS, true)) {
            $this->minRating = '';
        }

        if (! in_array($this->sort, PublicCatalogService::SORTS, true)) {
            $this->sort = 'popular';
        }
    }

    /** @return list<int> */
    private function normalizedCategoryIds(): array
    {
        $ids = [];
        foreach ($this->categories as $value) {
            if (is_numeric($value) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return list<string> */
    private function normalizedLevels(): array
    {
        $valid = [];
        foreach ($this->levels as $value) {
            if (is_string($value) && in_array($value, PublicCatalogService::LEVELS, true)) {
                $valid[] = $value;
            }
        }

        return array_values(array_unique($valid));
    }
}
