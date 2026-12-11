<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Tables\CategoriesTable;
use App\Filament\Support\FormValidation;
use App\Filament\Support\HasRecordFormActions;
use App\Services\ManageCategories;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCategory extends EditRecord
{
    use HasRecordFormActions;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CategoriesTable::deleteAction()];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return FormValidation::forSchema($this->form, fn (): Model => app(ManageCategories::class)->save($record, $data));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Thao tác trên danh mục thành công.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
