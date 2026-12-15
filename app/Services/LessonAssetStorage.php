<?php

namespace App\Services;

use App\Models\LessonAsset;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LessonAssetStorage
{
    /** @var array<string, list<string>> */
    public const ALLOWED_MIMES = [
        'video' => ['video/mp4', 'application/mp4', 'video/webm'],
        'document' => ['application/pdf'],
    ];

    /** @var array<string, list<string>> */
    public const ALLOWED_EXTENSIONS = [
        'video' => ['mp4', 'webm'],
        'document' => ['pdf'],
    ];

    public static function isManagedPath(string $path): bool
    {
        return preg_match('/\Alesson-assets\/[1-9][0-9]*\/(?:video|document)\/[A-Za-z0-9]{40}\.(?:mp4|webm|pdf)\z/', $path) === 1;
    }

    public function isS3Disk(string $diskName): bool
    {
        $diskConfig = config('filesystems.disks.'.$diskName);

        return is_array($diskConfig) && ($diskConfig['driver'] ?? null) === 's3';
    }

    public function videoUrlTtlSeconds(): int
    {
        return max(60, (int) config('course-basic.lesson_video_url_ttl_seconds', 900));
    }

    public function documentUrlTtlSeconds(): int
    {
        return max(60, (int) config('course-basic.lesson_document_url_ttl_seconds', 300));
    }

    public function exists(string $diskName, string $objectKey): bool
    {
        if (! self::isManagedPath($objectKey)) {
            return false;
        }

        return $this->disk($diskName)->exists($objectKey);
    }

    /**
     * @return array{
     *     storage_disk: string,
     *     object_key: string,
     *     original_name: string,
     *     mime_type: string,
     *     size_bytes: int,
     *     sha256: string
     * }
     */
    public function store(UploadedFile $file, int $courseId, string $kind): array
    {
        if ($courseId < 1) {
            throw new InvalidArgumentException('Invalid course identity.');
        }

        if (! isset(self::ALLOWED_MIMES[$kind])) {
            throw new InvalidArgumentException('Unsupported lesson asset kind.');
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            throw new RuntimeException('Không thể đọc tệp vừa tải lên.');
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        if (! in_array($mime, self::ALLOWED_MIMES[$kind], true)) {
            throw new InvalidArgumentException('Định dạng tệp không nằm trong danh sách cho phép.');
        }

        $normalizedMime = $mime === 'application/mp4' ? 'video/mp4' : $mime;
        $extension = $this->resolveExtension($normalizedMime, $kind);
        $diskName = $this->diskName();
        $fileName = Str::random(40).'.'.$extension;
        $directory = 'lesson-assets/'.$courseId.'/'.$kind;

        $storedPath = $this->disk($diskName)->putFileAs($directory, $file, $fileName);
        if (! is_string($storedPath) || ! self::isManagedPath($storedPath)) {
            throw new RuntimeException('Không thể lưu tệp bài học với đường dẫn hợp lệ.');
        }

        $sha256 = hash_file('sha256', $realPath);
        if (! is_string($sha256) || strlen($sha256) !== 64) {
            throw new RuntimeException('Không thể tính mã kiểm tra SHA-256 cho tệp.');
        }

        $sizeBytes = (int) ($file->getSize() ?: filesize($realPath));
        $originalName = Str::limit(basename((string) $file->getClientOriginalName()), 255, '');
        if ($originalName === '') {
            $originalName = $fileName;
        }

        return [
            'storage_disk' => $diskName,
            'object_key' => $storedPath,
            'original_name' => $originalName,
            'mime_type' => $normalizedMime,
            'size_bytes' => max(0, $sizeBytes),
            'sha256' => $sha256,
        ];
    }

    /**
     * Generate a short-lived AWS S3 Presigned GET URL for a private lesson asset.
     *
     * @return array{url: string, expires_at: CarbonImmutable}
     */
    public function temporaryUrl(
        string $diskName,
        string $objectKey,
        string $kind,
        string $mimeType,
        string $originalName,
        ?string $objectVersion = null,
        ?int $ttlSeconds = null,
        bool $download = false,
    ): array {
        if (! self::isManagedPath($objectKey)) {
            throw new InvalidArgumentException('Invalid managed lesson asset path.');
        }

        if (! isset(self::ALLOWED_MIMES[$kind])) {
            throw new InvalidArgumentException('Unsupported lesson asset kind.');
        }

        if (! in_array($mimeType, self::ALLOWED_MIMES[$kind], true)) {
            throw new InvalidArgumentException('Unsupported lesson asset MIME type.');
        }

        $disk = $this->disk($diskName);
        if (! $disk instanceof FilesystemAdapter) {
            throw new RuntimeException('Configured filesystem disk does not support temporary URLs.');
        }

        $resolvedTtl = $ttlSeconds ?? ($kind === 'document' ? $this->documentUrlTtlSeconds() : $this->videoUrlTtlSeconds());
        $resolvedTtl = max(60, $resolvedTtl);
        $expiresAt = CarbonImmutable::now()->addSeconds($resolvedTtl);
        $responseMime = $mimeType === 'application/mp4' ? 'video/mp4' : $mimeType;
        $safeName = $this->sanitizeFilename($originalName);

        $options = [
            'ResponseContentType' => $responseMime,
            'ResponseContentDisposition' => $this->contentDisposition($download, $safeName),
        ];

        if (is_string($objectVersion) && trim($objectVersion) !== '') {
            $options['VersionId'] = trim($objectVersion);
        }

        $url = $disk->temporaryUrl($objectKey, $expiresAt, $options);

        return [
            'url' => $url,
            'expires_at' => $expiresAt,
        ];
    }

    /** @param array<string, mixed> $file */
    public function streamRevisionFile(int $courseId, array $file): StreamedResponse|BinaryFileResponse|Response
    {
        $path = $file['object_key'] ?? '';
        if (($file['kind'] ?? '') === 'document' && ($file['storage_disk'] ?? '') === 'local'
            && preg_match('/\Ademo\/learnova-v2\/([a-f0-9]{64})\.txt\z/', $path, $matches)
            && $matches[1] === ($file['sha256'] ?? null)) {
            $disk = Storage::disk('local');
            abort_unless($disk->exists($path), 404);

            return $disk->response($path, 'bai-tap.txt', [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        abort_unless(str_starts_with($path, 'lesson-assets/'.$courseId.'/'), 404);
        $asset = (new LessonAsset)->forceFill($file + ['mime_type' => '', 'original_name' => basename($path)]);
        $response = $this->stream($asset);
        $disk = Storage::disk($asset->storage_disk);
        if ($asset->kind === 'video' && $disk instanceof LocalFilesystemAdapter) {
            return new BinaryFileResponse($disk->path($path), headers: $response->headers->all(), public: false);
        }

        return $response;
    }

    public function stream(LessonAsset $asset, ?Request $request = null): StreamedResponse|Response
    {
        return $this->streamRange(
            $request,
            $asset->storage_disk,
            $asset->object_key,
            $asset->kind,
            $asset->mime_type,
            $asset->original_name,
        );
    }

    public function streamRange(
        ?Request $request,
        string $diskName,
        string $objectKey,
        string $kind,
        string $mimeType,
        string $originalName,
        bool $download = false,
    ): StreamedResponse|Response {
        abort_unless(self::isManagedPath($objectKey), 404);
        abort_unless(isset(self::ALLOWED_MIMES[$kind]), 404);

        $disk = $this->disk($diskName);
        abort_unless($disk->exists($objectKey), 404);

        $detectedMime = $disk instanceof FilesystemAdapter ? ($disk->mimeType($objectKey) ?: $mimeType) : $mimeType;
        abort_unless(in_array($detectedMime, self::ALLOWED_MIMES[$kind], true), 404);

        $responseMime = $detectedMime === 'application/mp4' ? 'video/mp4' : $detectedMime;
        $safeName = $this->sanitizeFilename($originalName);
        $fileSize = (int) $disk->size($objectKey);

        $baseHeaders = [
            'Content-Type' => $responseMime,
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => $this->contentDisposition($download, $safeName),
        ];

        $rangeHeader = $request?->header('Range');
        if (! is_string($rangeHeader) || trim($rangeHeader) === '' || $fileSize <= 0) {
            return response()->stream(function () use ($disk, $objectKey): void {
                $stream = $disk->readStream($objectKey);
                if (! is_resource($stream)) {
                    return;
                }

                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            }, 200, array_merge($baseHeaders, [
                'Content-Length' => (string) $fileSize,
            ]));
        }

        $parsedRange = $this->parseByteRange($rangeHeader, $fileSize);
        if ($parsedRange === null) {
            return response('', 416, [
                'Content-Range' => sprintf('bytes */%d', $fileSize),
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        [$start, $end] = $parsedRange;
        $length = ($end - $start) + 1;

        return response()->stream(function () use ($disk, $objectKey, $start, $length): void {
            $stream = $disk->readStream($objectKey);
            if (! is_resource($stream)) {
                return;
            }

            try {
                if ($start > 0) {
                    $meta = stream_get_meta_data($stream);
                    if (($meta['seekable'] ?? false) === true) {
                        fseek($stream, $start);
                    } else {
                        $remainingSkip = $start;
                        while ($remainingSkip > 0 && ! feof($stream)) {
                            $chunk = fread($stream, min(8192, $remainingSkip));
                            if ($chunk === false || $chunk === '') {
                                break;
                            }
                            $remainingSkip -= strlen($chunk);
                        }
                    }
                }

                $remaining = $length;
                while ($remaining > 0 && ! feof($stream)) {
                    $chunk = fread($stream, min(8192, $remaining));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
            } finally {
                fclose($stream);
            }
        }, 206, array_merge($baseHeaders, [
            'Content-Length' => (string) $length,
            'Content-Range' => sprintf('bytes %d-%d/%d', $start, $end, $fileSize),
        ]));
    }

    public function deleteNewUpload(string $diskName, string $objectKey): void
    {
        if (! self::isManagedPath($objectKey)) {
            throw new InvalidArgumentException('Invalid managed lesson asset path.');
        }

        if (! $this->disk($diskName)->delete($objectKey)) {
            throw new RuntimeException('Không thể dọn tệp bài học mới tải lên.');
        }
    }

    /**
     * Parse single HTTP Range header (`bytes=start-end`, `bytes=start-`, `bytes=-suffix`).
     *
     * @return array{0: int, 1: int}|null
     */
    private function parseByteRange(string $rangeHeader, int $fileSize): ?array
    {
        if (preg_match('/\Abytes=(\d*)-(\d*)\z/i', trim($rangeHeader), $matches) !== 1) {
            return null;
        }

        $rawStart = $matches[1];
        $rawEnd = $matches[2];

        if ($rawStart === '' && $rawEnd === '') {
            return null;
        }

        if ($rawStart === '') {
            $suffixLength = (int) $rawEnd;
            if ($suffixLength <= 0) {
                return null;
            }
            $start = max(0, $fileSize - $suffixLength);
            $end = $fileSize - 1;

            return [$start, $end];
        }

        $start = (int) $rawStart;
        $end = $rawEnd === '' ? ($fileSize - 1) : min((int) $rawEnd, $fileSize - 1);

        if ($start < 0 || $start >= $fileSize || $start > $end) {
            return null;
        }

        return [$start, $end];
    }

    private function sanitizeFilename(string $originalName): string
    {
        return trim(str_replace(['"', '\\', "\r", "\n"], '', basename($originalName)));
    }

    private function contentDisposition(bool $download, string $safeName): string
    {
        $disposition = $download ? 'attachment' : 'inline';

        return $safeName !== '' ? sprintf('%s; filename="%s"', $disposition, $safeName) : $disposition;
    }

    private function resolveExtension(string $mime, string $kind): string
    {
        return match ($mime) {
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'application/pdf' => 'pdf',
            default => self::ALLOWED_EXTENSIONS[$kind][0],
        };
    }

    private function diskName(): string
    {
        return (string) config('course-basic.lesson_asset_disk', 'local');
    }

    private function disk(string $diskName): Filesystem
    {
        $diskConfig = config('filesystems.disks.'.$diskName);

        if (is_array($diskConfig) && ($diskConfig['driver'] ?? null) === 's3') {
            $bucket = $diskConfig['bucket'] ?? null;
            if (! is_string($bucket) || trim($bucket) === '') {
                throw new RuntimeException(
                    sprintf('Chưa cấu hình S3 bucket cho disk [%s]. Hãy thiết lập biến môi trường AWS_LESSON_ASSETS_BUCKET.', $diskName)
                );
            }
        }

        return Storage::disk($diskName);
    }
}
