<?php

namespace App\Services;

use App\Exceptions\MediaDeliveryUnavailableException;
use App\Models\Course;
use App\Models\CourseRevision;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LessonMediaAccessService
{
    public function __construct(
        private readonly LessonAssetStorage $storage,
    ) {}

    /**
     * Find the primary video asset inside a lesson snapshot array.
     *
     * @param  array<string, mixed>  $lessonSnapshot
     * @return array<string, mixed>|null
     */
    public function findVideoAsset(array $lessonSnapshot): ?array
    {
        $assets = is_array($lessonSnapshot['assets'] ?? null) ? $lessonSnapshot['assets'] : [];
        foreach ($assets as $asset) {
            if (is_array($asset) && ($asset['kind'] ?? null) === 'video') {
                return $asset;
            }
        }

        return null;
    }

    /**
     * Extract safe display metadata for document assets in a lesson snapshot (never exposes object_key/storage_disk).
     *
     * @param  array<string, mixed>  $lessonSnapshot
     * @return list<array{asset_id: string, original_name: string, mime_type: string, size_bytes: int, is_downloadable: bool}>
     */
    public function documentSummaries(array $lessonSnapshot): array
    {
        $assets = is_array($lessonSnapshot['assets'] ?? null) ? $lessonSnapshot['assets'] : [];
        $documents = [];

        foreach ($assets as $asset) {
            if (! is_array($asset) || ($asset['kind'] ?? null) !== 'document') {
                continue;
            }

            $assetId = (string) ($asset['asset_id'] ?? '');
            $objectKey = (string) ($asset['object_key'] ?? '');
            $mimeType = (string) ($asset['mime_type'] ?? '');

            if ($assetId === '') {
                continue;
            }

            $documents[] = [
                'asset_id' => $assetId,
                'original_name' => (string) ($asset['original_name'] ?? 'tai-lieu.pdf'),
                'mime_type' => $mimeType,
                'size_bytes' => max(0, (int) ($asset['size_bytes'] ?? 0)),
                'is_downloadable' => LessonAssetStorage::isManagedPath($objectKey)
                    && in_array($mimeType, LessonAssetStorage::ALLOWED_MIMES['document'], true),
            ];
        }

        return $documents;
    }

    /**
     * Issue a short-lived playback URL (AWS S3 Presigned GET URL or signed local Range route) for a lesson video.
     *
     * @param  array<string, mixed>  $lessonSnapshot
     * @return array{
     *     asset_id: string,
     *     url: string,
     *     mime_type: string,
     *     original_name: string,
     *     size_bytes: int,
     *     expires_at: string,
     *     ttl_seconds: int,
     *     delivery: 'presigned'|'local_range'
     * }|null
     */
    public function issueVideoSource(Course $course, CourseRevision $revision, array $lessonSnapshot): ?array
    {
        $videoAsset = $this->findVideoAsset($lessonSnapshot);
        if ($videoAsset === null) {
            return null;
        }

        $lessonId = (int) ($lessonSnapshot['lesson_id'] ?? 0);
        $assetId = (string) ($videoAsset['asset_id'] ?? '');
        $diskName = (string) ($videoAsset['storage_disk'] ?? '');
        $objectKey = (string) ($videoAsset['object_key'] ?? '');
        $objectVersion = is_string($videoAsset['object_version'] ?? null) ? $videoAsset['object_version'] : null;
        $mimeType = (string) ($videoAsset['mime_type'] ?? '');
        $originalName = (string) ($videoAsset['original_name'] ?? 'video.mp4');
        $sizeBytes = max(0, (int) ($videoAsset['size_bytes'] ?? 0));

        if ($assetId === '' || $diskName === '' || ! LessonAssetStorage::isManagedPath($objectKey)) {
            throw new MediaDeliveryUnavailableException('Tệp video bài học không hợp lệ hoặc chưa sẵn sàng.', 404);
        }

        if (! in_array($mimeType, LessonAssetStorage::ALLOWED_MIMES['video'], true)) {
            throw new MediaDeliveryUnavailableException('Định dạng video bài học không được hỗ trợ.', 404);
        }

        $normalizedMime = $mimeType === 'application/mp4' ? 'video/mp4' : $mimeType;
        $ttlSeconds = $this->storage->videoUrlTtlSeconds();

        if ($this->storage->isS3Disk($diskName)) {
            try {
                if (! $this->storage->exists($diskName, $objectKey)) {
                    throw new MediaDeliveryUnavailableException('Video bài học hiện chưa sẵn sàng trên máy chủ lưu trữ.', 404);
                }

                $signed = $this->storage->temporaryUrl(
                    $diskName,
                    $objectKey,
                    'video',
                    $normalizedMime,
                    $originalName,
                    $objectVersion,
                    $ttlSeconds,
                );

                return [
                    'asset_id' => $assetId,
                    'url' => $signed['url'],
                    'mime_type' => $normalizedMime,
                    'original_name' => $originalName,
                    'size_bytes' => $sizeBytes,
                    'expires_at' => $signed['expires_at']->toIso8601String(),
                    'ttl_seconds' => $ttlSeconds,
                    'delivery' => 'presigned',
                ];
            } catch (MediaDeliveryUnavailableException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->logSafeMediaError('video', $course->id, $lessonId, $assetId, $diskName, $exception);

                throw new MediaDeliveryUnavailableException(
                    'Không thể kết nối đến hệ thống phát video lúc này. Vui lòng thử lại sau ít phút.',
                    503,
                    $exception,
                );
            }
        }

        try {
            if (! $this->storage->exists($diskName, $objectKey)) {
                throw new MediaDeliveryUnavailableException('Video bài học hiện chưa sẵn sàng trên máy chủ lưu trữ.', 404);
            }
        } catch (MediaDeliveryUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->logSafeMediaError('video', $course->id, $lessonId, $assetId, $diskName, $exception);

            throw new MediaDeliveryUnavailableException(
                'Không thể truy cập tệp video bài học lúc này. Vui lòng thử lại sau ít phút.',
                503,
                $exception,
            );
        }

        $expiresAt = CarbonImmutable::now()->addSeconds($ttlSeconds);
        $signedLocalUrl = URL::temporarySignedRoute(
            'learning.lessons.stream',
            $expiresAt,
            [
                'course' => $course->slug,
                'lessonId' => $lessonId,
                'assetId' => $assetId,
                'rev' => $revision->id,
            ],
        );

        return [
            'asset_id' => $assetId,
            'url' => $signedLocalUrl,
            'mime_type' => $normalizedMime,
            'original_name' => $originalName,
            'size_bytes' => $sizeBytes,
            'expires_at' => $expiresAt->toIso8601String(),
            'ttl_seconds' => $ttlSeconds,
            'delivery' => 'local_range',
        ];
    }

    /**
     * Stream a local-disk video asset with full HTTP Range (206) support after verifying snapshot membership.
     *
     * @param  array<string, mixed>  $lessonSnapshot
     */
    public function streamLocalVideoAsset(Request $request, array $lessonSnapshot, string $assetId): StreamedResponse|Response
    {
        $asset = $this->findAssetByIdAndKind($lessonSnapshot, $assetId, 'video');
        abort_if($asset === null, 404);

        return $this->storage->streamRange(
            $request,
            (string) ($asset['storage_disk'] ?? ''),
            (string) ($asset['object_key'] ?? ''),
            'video',
            (string) ($asset['mime_type'] ?? ''),
            (string) ($asset['original_name'] ?? 'video.mp4'),
            download: false,
        );
    }

    /**
     * Deliver a private PDF document attached to a lesson in the published revision snapshot.
     *
     * @param  array<string, mixed>  $lessonSnapshot
     */
    public function deliverDocument(
        Request $request,
        Course $course,
        array $lessonSnapshot,
        string $assetId,
        bool $download = true,
    ): RedirectResponse|StreamedResponse|Response {
        $asset = $this->findAssetByIdAndKind($lessonSnapshot, $assetId, 'document');
        abort_if($asset === null, 404);

        $lessonId = (int) ($lessonSnapshot['lesson_id'] ?? 0);
        $diskName = (string) ($asset['storage_disk'] ?? '');
        $objectKey = (string) ($asset['object_key'] ?? '');
        $objectVersion = is_string($asset['object_version'] ?? null) ? $asset['object_version'] : null;
        $mimeType = (string) ($asset['mime_type'] ?? '');
        $originalName = (string) ($asset['original_name'] ?? 'tai-lieu.pdf');

        abort_unless(LessonAssetStorage::isManagedPath($objectKey), 404);
        abort_unless(in_array($mimeType, LessonAssetStorage::ALLOWED_MIMES['document'], true), 404);

        if ($this->storage->isS3Disk($diskName)) {
            try {
                if (! $this->storage->exists($diskName, $objectKey)) {
                    abort(404);
                }

                $signed = $this->storage->temporaryUrl(
                    $diskName,
                    $objectKey,
                    'document',
                    $mimeType,
                    $originalName,
                    $objectVersion,
                    $this->storage->documentUrlTtlSeconds(),
                    download: $download,
                );

                return redirect()->away($signed['url'], 302, [
                    'Cache-Control' => 'private, no-store',
                ]);
            } catch (Throwable $exception) {
                if ($exception instanceof HttpExceptionInterface) {
                    throw $exception;
                }

                $this->logSafeMediaError('document', $course->id, $lessonId, $assetId, $diskName, $exception);

                throw new MediaDeliveryUnavailableException(
                    'Không thể tải tài liệu bài học lúc này. Vui lòng thử lại sau ít phút.',
                    503,
                    $exception,
                );
            }
        }

        return $this->storage->streamRange(
            $request,
            $diskName,
            $objectKey,
            'document',
            $mimeType,
            $originalName,
            download: $download,
        );
    }

    /**
     * @param  array<string, mixed>  $lessonSnapshot
     * @return array<string, mixed>|null
     */
    private function findAssetByIdAndKind(array $lessonSnapshot, string $assetId, string $kind): ?array
    {
        $assets = is_array($lessonSnapshot['assets'] ?? null) ? $lessonSnapshot['assets'] : [];
        foreach ($assets as $asset) {
            if (is_array($asset)
                && (string) ($asset['asset_id'] ?? '') === $assetId
                && ($asset['kind'] ?? null) === $kind) {
                return $asset;
            }
        }

        return null;
    }

    private function logSafeMediaError(
        string $kind,
        int $courseId,
        int $lessonId,
        string $assetId,
        string $diskName,
        Throwable $exception,
    ): void {
        // Never log presigned URLs, query signatures, or credential payloads.
        Log::warning('Lesson media access failed.', [
            'kind' => $kind,
            'course_id' => $courseId,
            'lesson_id' => $lessonId,
            'asset_id' => $assetId,
            'storage_disk' => $diskName,
            'exception_class' => $exception::class,
            'error_code' => $exception->getCode(),
        ]);
    }
}
