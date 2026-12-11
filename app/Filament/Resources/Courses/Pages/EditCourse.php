<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Support\CourseManagementActions;
use App\Filament\Support\HasRecordFormActions;
use App\Models\User;
use App\Services\CourseGovernance;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;

class EditCourse extends EditRecord
{
    use HasRecordFormActions;

    protected static string $resource = CourseResource::class;

    /** @var array<string, mixed> */
    protected array $beforeSaveSnapshot = [];

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Không tìm thấy thông tin khóa học.')
                ->danger()
                ->send();

            throw new HttpResponseException(redirect(static::getResource()::getUrl('index')));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Xem chi tiết'),
            CourseManagementActions::deleteAction(label: 'Xóa khóa học'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();

        $this->beforeSaveSnapshot = $record->only([
            'title',
            'slug',
            'category_id',
            'level',
            'price',
            'sale_price',
            'thumbnail',
            'short_description',
            'description',
            'objectives',
            'prerequisites',
        ]);

        return $data;
    }

    protected function afterSave(): void
    {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return;
        }

        $record = $this->getRecord()->fresh();

        if ($record === null) {
            return;
        }

        $afterSnapshot = $record->only(array_keys($this->beforeSaveSnapshot));

        $changedBefore = [];
        $changedAfter = [];

        foreach ($this->beforeSaveSnapshot as $key => $oldValue) {
            $newValue = $afterSnapshot[$key] ?? null;

            if ((string) $oldValue !== (string) $newValue) {
                $changedBefore[$key] = $oldValue;
                $changedAfter[$key] = $newValue;
            }
        }

        if ($changedBefore !== []) {
            app(CourseGovernance::class)->recordMetadataUpdate($actor, $record, $changedBefore, $changedAfter);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Cập nhật khóa học thành công.';
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }
}
