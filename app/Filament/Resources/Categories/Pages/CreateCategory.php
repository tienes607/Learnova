<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Support\FormValidation;
use App\Filament\Support\HasRecordFormActions;
use App\Filament\Support\RemembersNewFormData;
use App\Models\Category;
use App\Services\ManageCategories;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use HasRecordFormActions;
    use RemembersNewFormData;

    protected static string $resource = CategoryResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Category
    {
        return FormValidation::forSchema($this->form, fn (): Category => app(ManageCategories::class)->save(new Category, $data));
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
