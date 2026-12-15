<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageCategories
{
    /** @return array<int, string> */
    public function parentOptions(?Category $category): array
    {
        $categories = Category::query()->orderBy('name')->get(['id', 'parent_id', 'name']);

        return $categories->except($this->subtreeIds($categories, $category))->pluck('name', 'id')->all();
    }

    /** @param array{name: string, slug: string, parent_id?: int|string|null, description?: ?string} $data */
    public function save(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            $categories = Category::query()->orderBy('id')->lockForUpdate()->get(['id', 'parent_id']);
            if ($category->exists) {
                $category = $categories->findOrFail($category->getKey());
            }

            if (Category::query()->where('name', $data['name'])
                ->when($category->exists, fn (Builder $query): Builder => $query->whereKeyNot($category->getKey()))
                ->exists()) {
                throw ValidationException::withMessages(['name' => 'Tên danh mục đã được sử dụng.']);
            }

            $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $category->parent_id;
            if ($parentId !== null && (! $categories->find($parentId) || in_array((int) $parentId, $this->subtreeIds($categories, $category), true))) {
                throw ValidationException::withMessages(['parent_id' => 'Danh mục cha không hợp lệ.']);
            }

            unset($data['parent_id']);
            $category->fill($data);
            $category->parent_id = $parentId;
            $category->save();

            return $category;
        }, attempts: 3);
    }

    /** @param list<int> $ids */
    public function delete(array $ids): bool
    {
        return DB::transaction(function () use ($ids): bool {
            $categories = Category::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $hasHistory = Category::query()->whereKey($ids)->where(function (Builder $query): void {
                $query->whereHas('courses', fn (Builder $courses): Builder => $courses->withTrashed())
                    ->orHas('revisions')->orHas('auditLogs');
            })->exists();

            if ($hasHistory) {
                return false;
            }

            Category::whereIn('parent_id', $ids)->update(['parent_id' => null]);
            foreach ($categories as $category) {
                $category->delete();
            }

            return true;
        }, attempts: 3);
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return list<int>
     */
    private function subtreeIds(Collection $categories, ?Category $category): array
    {
        if (! $category?->exists) {
            return [];
        }

        $children = $categories->groupBy('parent_id');
        $pending = [$category->getKey()];
        $visited = [];
        while ($pending !== []) {
            $id = array_pop($pending);
            if (isset($visited[$id])) {
                continue;
            }

            $visited[$id] = true;
            foreach ($children->get($id, []) as $child) {
                $pending[] = $child->getKey();
            }
        }

        return array_keys($visited);
    }
}
