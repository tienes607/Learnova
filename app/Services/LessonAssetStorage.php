<?php

namespace App\Services;

use App\Models\LessonAsset;
use Illuminate\Filesystem\LocalFilesystemAdapter;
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

        $storedPath = Storage::disk($diskName)->putFileAs($directory, $file, $fileName);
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

    /** @param array<string, mixed> $file */
    public function streamRevisionFile(int $courseId, array $file): StreamedResponse|BinaryFileResponse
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
        $asset = (new LessonAsset)->forceFill($file);
        $response = $this->stream($asset);
        $disk = Storage::disk($asset->storage_disk);
        if ($asset->kind === 'video' && $disk instanceof LocalFilesystemAdapter) {
            return new BinaryFileResponse($disk->path($path), headers: $response->headers->all(), public: false);
        }

        return $response;
    }

    public function stream(LessonAsset $asset): StreamedResponse
    {
        abort_unless(self::isManagedPath($asset->object_key), 404);
        abort_unless(isset(self::ALLOWED_MIMES[$asset->kind]), 404);

        $disk = Storage::disk($asset->storage_disk);
        abort_unless($disk->exists($asset->object_key), 404);

        $mime = $disk->mimeType($asset->object_key) ?: $asset->mime_type;
        abort_unless(in_array($mime, self::ALLOWED_MIMES[$asset->kind], true), 404);

        $responseMime = $mime === 'application/mp4' ? 'video/mp4' : $mime;
        $safeName = str_replace(['"', "\r", "\n"], '', basename($asset->original_name));

        return $disk->response($asset->object_key, $safeName !== '' ? $safeName : null, [
            'Content-Type' => $responseMime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function deleteNewUpload(string $diskName, string $objectKey): void
    {
        if (! self::isManagedPath($objectKey)) {
            throw new InvalidArgumentException('Invalid managed lesson asset path.');
        }

        if (! Storage::disk($diskName)->delete($objectKey)) {
            throw new RuntimeException('Không thể dọn tệp bài học mới tải lên.');
        }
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
}
