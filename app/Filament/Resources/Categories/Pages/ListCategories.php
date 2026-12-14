<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use PDOException;

class ListCategories extends ListRecords
{
    use HandlesTableLoadFailures;

    protected static string $resource = CategoryResource::class;

    #[Locked]
    public bool $showCategoryTable = false;

    #[Locked]
    public bool $treeLoadFailed = false;

    public function mount(): void
    {
        parent::mount();

        $this->showCategoryTable = request()->query('view') === 'table';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('switchCategoryView')
                ->label(fn (): string => $this->showCategoryTable ? 'Dạng cây' : 'Dạng bảng')
                ->icon(fn (): Heroicon => $this->showCategoryTable ? Heroicon::OutlinedQueueList : Heroicon::OutlinedTableCells)
                ->color('gray')
                ->visible(fn (): bool => $this->showCategoryTable || ! $this->categoryTree['unavailable'])
                ->url(fn (): string => $this->getResourceUrl('index', $this->showCategoryTable ? [] : ['view' => 'table'])),
            CreateAction::make()->label('Thêm danh mục'),
        ];
    }

    public function getSubheading(): ?string
    {
        if (! $this->showCategoryTable && $this->categoryTree['unavailable']) {
            return 'Không thể hiển thị cây danh mục. Đang hiển thị dạng bảng.';
        }

        return null;
    }

    public function content(Schema $schema): Schema
    {
        if ($this->showCategoryTable || $this->categoryTree['unavailable']) {
            return parent::content($schema);
        }

        return $schema->components([
            View::make('filament.resources.categories.category-tree')
                ->viewData(fn (): array => [
                    'branches' => $this->categoryTree['branches'],
                    'recordActions' => $this->getTable()->getRecordActions(),
                ]),
        ]);
    }

    /**
     * @return array{branches: list<array{category: Category, children: array}>, unavailable: bool}
     */
    #[Computed]
    public function categoryTree(): array
    {
        if ($this->treeLoadFailed) {
            return ['branches' => [], 'unavailable' => true];
        }

        try {
            $categoriesByParent = CategoryResource::getEloquentQuery()
                ->withCount('courses')
                ->orderBy('name')
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Category $category): int|string => $category->parent_id ?? 'root');
        } catch (PDOException $exception) {
            report($exception);
            $this->treeLoadFailed = true;

            return ['branches' => [], 'unavailable' => true];
        }

        $branches = $this->buildBranches($categoriesByParent, 'root');

        return [
            'branches' => $branches,
            'unavailable' => $categoriesByParent->isNotEmpty(),
        ];
    }

    protected function afterActionCalled(Action $action): void
    {
        unset($this->categoryTree);
        $this->cacheSchema('content', null);
    }

    /**
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, Category>>  $categoriesByParent
     * @return list<array{category: Category, children: array}>
     */
    private function buildBranches(Collection $categoriesByParent, int|string $parentId): array
    {
        $branches = [];

        foreach ($categoriesByParent->pull($parentId, []) as $category) {
            $branches[] = [
                'category' => $category,
                'children' => $this->buildBranches($categoriesByParent, $category->getKey()),
            ];
        }

        return $branches;
    }
}
