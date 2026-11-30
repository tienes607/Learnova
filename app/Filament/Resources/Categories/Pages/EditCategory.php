<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (Category $record, DeleteAction $action): void {
                    $courseCount = $record->courses()->count();

                    if ($courseCount > 0) {
                        Notification::make()
                            ->title("Không thể xóa danh mục đang có {$courseCount} khóa học.")
                            ->body('Vui lòng chuyển khóa học sang danh mục khác trước.')
                            ->danger()
                            ->send();

                        $action->cancel();

                        return;
                    }

                    $childrenCount = $record->children()->count();

                    if ($childrenCount > 0) {
                        $record->children()->update(['parent_id' => null]);
                    }
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $record->parent_id;
        unset($data['parent_id']);

        $record->fill($data);
        $record->parent_id = $parentId;
        $record->save();

        return $record;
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
