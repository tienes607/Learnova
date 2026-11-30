<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Category
    {
        $parentId = $data['parent_id'] ?? null;
        unset($data['parent_id']);

        /** @var Category $record */
        $record = Category::create($data);

        if ($parentId !== null) {
            $record->parent_id = (int) $parentId;
            $record->save();
        }

        return $record;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Thao tác trên danh mục thành công.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
