<?php

use App\Services\CourseThumbnailStorage;
use App\Services\LessonAssetStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Storage;

test('both S3 disks use the AWS SDK default credential provider chain without hardcoded keys or profile overrides', function (string $diskName): void {
    $disk = config("filesystems.disks.{$diskName}");

    expect($disk)->toBeArray()
        ->and($disk['driver'] ?? null)->toBe('s3')
        ->and($disk['use_aws_shared_config_files'] ?? null)->toBeTrue()
        ->and($disk)->not->toHaveKeys(['key', 'secret', 'token', 'credentials', 'profile']);
})->with([
    'thumbnails disk' => ['course_thumbnails_s3'],
    'lesson assets disk' => ['lesson_assets_s3'],
]);

test('course_thumbnails_s3 and lesson_assets_s3 configure independent buckets without fallback', function (): void {
    $repository = Env::getRepository();
    $previousThumbBucket = $repository->get('AWS_BUCKET');
    $previousLessonBucket = $repository->get('AWS_LESSON_ASSETS_BUCKET');

    try {
        $repository->set('AWS_BUCKET', 'learnova-dev-thumbnails');
        $repository->clear('AWS_LESSON_ASSETS_BUCKET');

        /** @var array<string, mixed> $filesystems */
        $filesystems = require base_path('config/filesystems.php');

        expect($filesystems['disks']['course_thumbnails_s3']['bucket'])->toBe('learnova-dev-thumbnails')
            ->and($filesystems['disks']['lesson_assets_s3']['bucket'])->toBeNull();
    } finally {
        if ($previousThumbBucket === null) {
            $repository->clear('AWS_BUCKET');
        } else {
            $repository->set('AWS_BUCKET', $previousThumbBucket);
        }

        if ($previousLessonBucket === null) {
            $repository->clear('AWS_LESSON_ASSETS_BUCKET');
        } else {
            $repository->set('AWS_LESSON_ASSETS_BUCKET', $previousLessonBucket);
        }
    }
});

test('CourseThumbnailStorage throws a clear configuration error when AWS_BUCKET is missing on S3 disk', function (): void {
    config([
        'course-basic.thumbnail_disk' => 'course_thumbnails_s3',
        'filesystems.disks.course_thumbnails_s3.driver' => 's3',
        'filesystems.disks.course_thumbnails_s3.bucket' => '',
    ]);

    expect(fn () => app(CourseThumbnailStorage::class)->store(
        UploadedFile::fake()->image('cover.png'),
        1,
    ))->toThrow(RuntimeException::class, 'AWS_BUCKET');
});

test('LessonAssetStorage throws a clear configuration error when AWS_LESSON_ASSETS_BUCKET is missing even if AWS_BUCKET is set', function (): void {
    config([
        'course-basic.lesson_asset_disk' => 'lesson_assets_s3',
        'filesystems.disks.course_thumbnails_s3.bucket' => 'learnova-dev-thumbnails',
        'filesystems.disks.lesson_assets_s3.driver' => 's3',
        'filesystems.disks.lesson_assets_s3.bucket' => null,
    ]);

    expect(fn () => app(LessonAssetStorage::class)->store(
        UploadedFile::fake()->create('handout.pdf', 10, 'application/pdf'),
        1,
        'document',
    ))->toThrow(RuntimeException::class, 'AWS_LESSON_ASSETS_BUCKET');
});

test('S3 disks resolve injected OIDC-style temporary environment credentials through the default provider chain', function (): void {
    $previousKey = getenv('AWS_ACCESS_KEY_ID');
    $previousSecret = getenv('AWS_SECRET_ACCESS_KEY');
    $previousToken = getenv('AWS_SESSION_TOKEN');

    try {
        putenv('AWS_ACCESS_KEY_ID=ASIAEXAMPLEOIDCKEY123');
        putenv('AWS_SECRET_ACCESS_KEY=example-oidc-secret-value');
        putenv('AWS_SESSION_TOKEN=example-oidc-session-token');

        config([
            'filesystems.disks.lesson_assets_s3.bucket' => 'learnova-oidc-test-bucket',
            'filesystems.disks.lesson_assets_s3.region' => 'ap-southeast-1',
        ]);
        Storage::forgetDisk('lesson_assets_s3');

        $credentials = Storage::disk('lesson_assets_s3')->getClient()->getCredentials()->wait();

        expect($credentials->getAccessKeyId())->toBe('ASIAEXAMPLEOIDCKEY123')
            ->and($credentials->getSecurityToken())->toBe('example-oidc-session-token');
    } finally {
        Storage::forgetDisk('lesson_assets_s3');

        if ($previousKey === false) {
            putenv('AWS_ACCESS_KEY_ID');
        } else {
            putenv('AWS_ACCESS_KEY_ID='.$previousKey);
        }

        if ($previousSecret === false) {
            putenv('AWS_SECRET_ACCESS_KEY');
        } else {
            putenv('AWS_SECRET_ACCESS_KEY='.$previousSecret);
        }

        if ($previousToken === false) {
            putenv('AWS_SESSION_TOKEN');
        } else {
            putenv('AWS_SESSION_TOKEN='.$previousToken);
        }
    }
});
