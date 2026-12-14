<?php

use App\Services\LessonAssetStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function validVideoKey(int $courseId = 12): string
{
    return 'lesson-assets/'.$courseId.'/video/'.str_repeat('a', 40).'.mp4';
}

function minimalMp4Payload(int $size = 2048): string
{
    // Valid MP4 ftyp header followed by deterministic bytes so finfo detects video/mp4
    $header = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";
    $bodyLength = max(0, $size - strlen($header));
    $body = '';
    for ($i = 0; $i < $bodyLength; $i++) {
        $body .= chr(65 + ($i % 26));
    }

    return $header.$body;
}

test('streamRange returns 200 with Accept-Ranges bytes when no Range header is sent', function (): void {
    Storage::fake('local');
    $key = validVideoKey(7);
    $bytes = minimalMp4Payload(1024);
    Storage::disk('local')->put($key, $bytes);

    $storage = app(LessonAssetStorage::class);
    $request = Request::create('/stream', 'GET');
    $response = $storage->streamRange($request, 'local', $key, 'video', 'video/mp4', 'bai-hoc.mp4');

    expect($response)->toBeInstanceOf(StreamedResponse::class)
        ->and($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Accept-Ranges'))->toBe('bytes')
        ->and($response->headers->get('Content-Length'))->toBe('1024')
        ->and($response->headers->get('Content-Type'))->toBe('video/mp4')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    ob_start();
    $response->sendContent();
    $output = (string) ob_get_clean();

    expect($output)->toBe($bytes);
});

test('streamRange returns 206 Partial Content with exact byte slice for bounded and open-ended ranges', function (): void {
    Storage::fake('local');
    $key = validVideoKey(7);
    $bytes = minimalMp4Payload(1024);
    Storage::disk('local')->put($key, $bytes);

    $storage = app(LessonAssetStorage::class);

    // Bounded range bytes=100-199
    $request = Request::create('/stream', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=100-199']);
    $response = $storage->streamRange($request, 'local', $key, 'video', 'video/mp4', 'bai-hoc.mp4');

    expect($response->getStatusCode())->toBe(206)
        ->and($response->headers->get('Content-Range'))->toBe('bytes 100-199/1024')
        ->and($response->headers->get('Content-Length'))->toBe('100');

    ob_start();
    $response->sendContent();
    $slice = (string) ob_get_clean();
    expect($slice)->toBe(substr($bytes, 100, 100));

    // Open-ended range bytes=900-
    $openRequest = Request::create('/stream', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=900-']);
    $openResponse = $storage->streamRange($openRequest, 'local', $key, 'video', 'video/mp4', 'bai-hoc.mp4');

    expect($openResponse->getStatusCode())->toBe(206)
        ->and($openResponse->headers->get('Content-Range'))->toBe('bytes 900-1023/1024')
        ->and($openResponse->headers->get('Content-Length'))->toBe('124');

    ob_start();
    $openResponse->sendContent();
    $tail = (string) ob_get_clean();
    expect($tail)->toBe(substr($bytes, 900, 124));
});

test('streamRange returns 416 Range Not Satisfiable for out-of-bounds or malformed byte range', function (): void {
    Storage::fake('local');
    $key = validVideoKey(9);
    Storage::disk('local')->put($key, minimalMp4Payload(512));

    $storage = app(LessonAssetStorage::class);
    $request = Request::create('/stream', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=600-700']);
    $response = $storage->streamRange($request, 'local', $key, 'video', 'video/mp4', 'bai-hoc.mp4');

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getStatusCode())->toBe(416)
        ->and($response->headers->get('Content-Range'))->toBe('bytes */512');
});

test('streamRange rejects unmanaged paths with 404', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('private/evil.mp4', minimalMp4Payload(256));

    $storage = app(LessonAssetStorage::class);
    $request = Request::create('/stream', 'GET');

    expect(fn () => $storage->streamRange($request, 'local', 'private/evil.mp4', 'video', 'video/mp4', 'evil.mp4'))
        ->toThrow(NotFoundHttpException::class);
});

test('temporaryUrl signs managed asset with configured TTL, content type, disposition, and optional VersionId', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));

    try {
        Storage::fake('local');
        $captured = [];
        Storage::disk('local')->buildTemporaryUrlsUsing(function (string $path, DateTimeInterface $expiration, array $options) use (&$captured): string {
            $captured = [
                'path' => $path,
                'expiration' => $expiration,
                'options' => $options,
            ];

            return 'https://s3.ap-southeast-1.amazonaws.com/learnova-dev-lesson-assets/'.$path.'?X-Amz-Signature=test';
        });

        config()->set('course-basic.lesson_video_url_ttl_seconds', 900);

        $storage = app(LessonAssetStorage::class);
        $key = validVideoKey(15);

        $result = $storage->temporaryUrl(
            'local',
            $key,
            'video',
            'application/mp4',
            'bai-giang-01.mp4',
            'ver-abc-123',
        );

        expect($result['url'])->toStartWith('https://s3.ap-southeast-1.amazonaws.com/learnova-dev-lesson-assets/'.$key)
            ->and($result['expires_at']->toIso8601String())->toBe('2026-12-14T10:15:00+00:00')
            ->and($captured['path'])->toBe($key)
            ->and($captured['options']['ResponseContentType'])->toBe('video/mp4')
            ->and($captured['options']['ResponseContentDisposition'])->toBe('inline; filename="bai-giang-01.mp4"')
            ->and($captured['options']['VersionId'])->toBe('ver-abc-123');
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('temporaryUrl throws RuntimeException when S3 bucket is missing', function (): void {
    config()->set('filesystems.disks.lesson_assets_s3.driver', 's3');
    config()->set('filesystems.disks.lesson_assets_s3.bucket', null);

    $storage = app(LessonAssetStorage::class);

    expect(fn () => $storage->temporaryUrl('lesson_assets_s3', validVideoKey(15), 'video', 'video/mp4', 'video.mp4'))
        ->toThrow(RuntimeException::class, 'AWS_LESSON_ASSETS_BUCKET');
});
