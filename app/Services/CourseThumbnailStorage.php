<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CourseThumbnailStorage
{
    public static function isManagedPath(string $path): bool
    {
        return preg_match('/\Acourse-thumbnails\/[1-9][0-9]*\/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)\z/', $path) === 1;
    }

    public function store(UploadedFile $file, int $instructorId): string
    {
        if ($instructorId < 1) {
            throw new InvalidArgumentException('Invalid instructor identity.');
        }

        $path = $this->disk()->putFile('course-thumbnails/'.$instructorId, $file);

        if (! is_string($path) || ! self::isManagedPath($path)) {
            throw new RuntimeException('Không thể lưu thumbnail với key hợp lệ.');
        }

        return $path;
    }

    public function stream(string $path): StreamedResponse
    {
        $mime = $this->readableMime($path);

        return $this->disk()->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function temporaryUrl(string $path, int $ttlSeconds): string
    {
        if ($ttlSeconds < 1) {
            throw new InvalidArgumentException('Signed URL TTL must be approved and positive.');
        }

        $mime = $this->readableMime($path);

        return $this->disk()->temporaryUrl(
            $path,
            now()->addSeconds($ttlSeconds),
            [
                'ResponseContentType' => $mime,
                'ResponseCacheControl' => 'private, no-store',
            ],
        );
    }

    public function deleteNewUpload(string $path): void
    {
        if (! self::isManagedPath($path)) {
            throw new InvalidArgumentException('Invalid managed thumbnail path.');
        }

        if (! $this->disk()->delete($path)) {
            throw new RuntimeException('Không thể dọn thumbnail mới.');
        }
    }

    private function readableMime(string $path): string
    {
        abort_unless(self::isManagedPath($path), 404);
        $disk = $this->disk();

        try {
            abort_unless($disk->exists($path), 404);
            $mime = $disk->mimeType($path);
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('Course thumbnail storage read failed.', [
                'disk' => $this->diskName(),
                'exception' => $exception::class,
            ]);

            abort(503, 'Không thể tải ảnh đại diện khóa học lúc này.');
        }

        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $mime;
    }

    private function diskName(): string
    {
        return (string) config('course-basic.thumbnail_disk');
    }

    private function disk(): Filesystem
    {
        $diskName = $this->diskName();
        $diskConfig = config('filesystems.disks.'.$diskName);

        if (is_array($diskConfig) && ($diskConfig['driver'] ?? null) === 's3') {
            $bucket = $diskConfig['bucket'] ?? null;
            if (! is_string($bucket) || trim($bucket) === '') {
                throw new RuntimeException(
                    sprintf('Chưa cấu hình S3 bucket cho disk [%s]. Hãy thiết lập biến môi trường AWS_BUCKET.', $diskName)
                );
            }
        }

        return Storage::disk($diskName);
    }
}
