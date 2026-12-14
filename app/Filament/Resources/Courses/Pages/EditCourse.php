<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Support\CourseManagementActions;
use App\Filament\Support\HasRecordFormActions;
use App\Services\CourseBasicService;
use App\Services\CourseGovernance;
use App\Services\CourseThumbnailStorage;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Locked;
use Throwable;

class EditCourse extends EditRecord
{
    use HasRecordFormActions;

    protected static string $resource = CourseResource::class;

    #[Locked]
    public int $contentVersion;

    #[Locked]
    public ?int $publishedRevisionId = null;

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
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        $this->contentVersion = $record->content_version;
        $this->publishedRevisionId = $record->published_revision_id;

        [$metadata] = app(CourseGovernance::class)->editableMetadata($record);

        return array_replace($data, $metadata);
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $upload = $data['thumbnail'] ?? null;
        if ($upload instanceof UploadedFile) {
            $data['thumbnail'] = app(CourseThumbnailStorage::class)->store($upload, $record->instructor_id);
        }

        try {
            $updated = app(CourseGovernance::class)->updateMetadata(
                auth()->user(), $record, $data, $this->contentVersion, $this->publishedRevisionId,
            );
        } catch (Throwable $exception) {
            if ($upload instanceof UploadedFile) {
                app(CourseBasicService::class)->discardUnreferencedUpload($data['thumbnail']);
            }

            throw $exception;
        }

        $this->contentVersion = $updated->content_version;
        $this->publishedRevisionId = $updated->published_revision_id;

        return $this->record = $updated;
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
