<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CourseBasicService
{
    public function __construct(
        private CourseThumbnailStorage $thumbnails,
        private CoursePublicationValidator $validator = new CoursePublicationValidator,
    ) {}

    /**
     * @param array{title: string, category_id: int|string, price: string,
     *     sale_price?: ?string, short_description?: ?string, description?: ?string,
     *     objectives?: ?string, prerequisites?: ?string, level?: ?string,
     *     content_version?: int|string} $data
     */
    public function save(User $actor, array $data, ?UploadedFile $thumbnail, ?Course $course = null): Course
    {
        Gate::forUser($actor)->authorize($course === null ? 'createAsInstructor' : 'updateAsInstructor', $course ?? Course::class);
        $newPath = null;

        try {
            if ($thumbnail !== null) {
                $newPath = $this->thumbnails->store($thumbnail, (int) $actor->id);
            }

            return DB::transaction(function () use ($actor, $data, $newPath, $course): Course {
                $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->id);
                $editing = $course !== null;
                $draft = $editing
                    ? Course::query()->lockForUpdate()->findOrFail($course->id)
                    : new Course;

                Gate::forUser($lockedActor)->authorize($editing ? 'updateAsInstructor' : 'createAsInstructor', $editing ? $draft : Course::class);

                if ($editing && (string) $draft->content_version !== (string) $data['content_version']) {
                    abort(409, 'Bản nháp đã thay đổi. Hãy tải lại trang trước khi lưu.');
                }

                $category = Category::query()->sharedLock()->find($data['category_id']);
                if ($category === null) {
                    throw ValidationException::withMessages(['category_id' => 'Danh mục không tồn tại.']);
                }

                $beforePrice = $editing ? $draft->only(['price', 'sale_price', 'currency']) : null;
                $draft->title = $data['title'];
                $draft->category()->associate($category);
                $draft->short_description = $data['short_description'] ?? null;
                $draft->description = $data['description'] ?? null;
                $draft->objectives = $data['objectives'] ?? null;
                $draft->prerequisites = $data['prerequisites'] ?? null;
                $draft->level = $data['level'] ?? null;
                $draft->price = $data['price'];
                $draft->sale_price = $data['sale_price'] ?? null;

                if ($newPath !== null) {
                    $draft->thumbnail = $newPath;
                }

                if (! $editing) {
                    $draft->instructor()->associate($lockedActor);
                    $draft->slug = (string) Str::uuid();
                    $draft->status = 'draft';
                    $draft->currency = 'VND';
                    $draft->content_version = 1;
                } elseif ($draft->isDirty()) {
                    abort_if($draft->content_version >= 4294967295, 409, 'Phiên bản đã đạt giới hạn lưu trữ.');
                    $draft->content_version++;
                }

                $this->validator->validateLivePriceChange($draft);
                $priceChanged = ! $editing || $draft->isDirty(['price', 'sale_price']);
                $draft->saveOrFail();

                if ($priceChanged) {
                    $audit = new AuditLog;
                    $audit->actor_id = $lockedActor->id;
                    $audit->course_id = $draft->id;
                    $audit->action = $editing ? 'course.price_updated' : 'course.price_initialized';
                    $audit->idempotency_key = 'course-price:'.Str::uuid();
                    $audit->before_data = $beforePrice;
                    $audit->after_data = $draft->only(['price', 'sale_price', 'currency']);
                    $audit->occurred_at = now();
                    $audit->saveOrFail();
                }

                return $draft;
            }, 1);
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $this->discardUnreferencedUpload($newPath);
            }

            throw $exception;
        }
    }

    public function discardUnreferencedUpload(string $path): void
    {
        try {
            if (! CourseThumbnailStorage::isManagedPath($path)
                || Course::withTrashed()->where('thumbnail', $path)->exists()
                || CourseRevision::query()->where('thumbnail', $path)->exists()) {
                return;
            }

            $this->thumbnails->deleteNewUpload($path);
        } catch (Throwable $cleanupException) {
            report($cleanupException);
        }
    }
}
