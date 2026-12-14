<?php

use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LearningFixture;

uses(DatabaseTransactions::class);

test('authorized learner receives signed local stream URL supporting HTTP 206 Range and never sees object_key', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    $page = $this->actingAs($student)
        ->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]));

    $page->assertOk()
        ->assertSee('data-learnova-video-player', false)
        ->assertDontSee($fx['videoAsset']->object_key, false);

    $mediaResponse = $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ]);

    $mediaResponse->assertOk()
        ->assertJsonPath('delivery', 'local_range')
        ->assertJsonPath('mime_type', 'video/mp4')
        ->assertJsonStructure(['asset_id', 'url', 'mime_type', 'expires_at', 'ttl_seconds', 'delivery']);

    $signedUrl = (string) $mediaResponse->json('url');

    // Stream with HTTP Range header (206 Partial Content)
    $stream = $this->actingAs($student)
        ->withHeader('Range', 'bytes=0-255')
        ->get($signedUrl);

    $stream->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-255/2048')
        ->assertHeader('Accept-Ranges', 'bytes')
        ->assertHeader('Content-Type', 'video/mp4');

    // Tampered signature must be rejected with 403
    $this->actingAs($student)
        ->get($signedUrl.'tampered')
        ->assertForbidden();

    // Even with a valid signed URL, another user without grant is rejected with 403
    $otherStudent = User::factory()->create();
    $this->actingAs($otherStudent)
        ->get($signedUrl)
        ->assertForbidden();
});

test('S3 disk issues Presigned URL with VersionId, refreshes on demand, and handles S3 errors without leaking URL to logs', function (): void {
    Storage::fake('lesson_assets_s3');
    $fx = LearningFixture::publishedCourseWithVideo('lesson_assets_s3');
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    config()->set('filesystems.disks.lesson_assets_s3.driver', 's3');
    config()->set('filesystems.disks.lesson_assets_s3.bucket', 'learnova-dev-lesson-assets');

    $capturedOptions = [];
    Storage::disk('lesson_assets_s3')->buildTemporaryUrlsUsing(
        function (string $path, DateTimeInterface $expiration, array $options) use (&$capturedOptions): string {
            $capturedOptions = $options;

            return 'https://learnova-dev-lesson-assets.s3.ap-southeast-1.amazonaws.com/'.$path.'?X-Amz-Signature=secret-sig';
        }
    );

    $response = $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ]);

    $response->assertOk()
        ->assertJsonPath('delivery', 'presigned')
        ->assertJsonPath('mime_type', 'video/mp4');

    expect((string) $response->json('url'))->toContain('https://learnova-dev-lesson-assets.s3.ap-southeast-1.amazonaws.com/')
        ->and($capturedOptions['VersionId'] ?? null)->toBe('s3-ver-001')
        ->and($capturedOptions['ResponseContentType'] ?? null)->toBe('video/mp4');

    // Simulate S3 outage/error during refresh and ensure signed URLs are never logged
    Log::spy();
    Storage::disk('lesson_assets_s3')->buildTemporaryUrlsUsing(function (): string {
        throw new RuntimeException('Simulated S3 connection timeout for ?X-Amz-Signature=secret-sig');
    });

    $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertStatus(503)
        ->assertJsonStructure(['message']);

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
        $serialized = json_encode($context);

        return str_contains($message, 'Lesson media access failed')
            && ! str_contains((string) $serialized, 'X-Amz-Signature')
            && ! str_contains((string) $serialized, 'secret-sig');
    });
});

test('missing video file renders graceful error state on page and returns 404 on media-url refresh', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local', seedFiles: false);
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    $this->actingAs($student)
        ->get(route('learning.lessons.show', [$fx['course'], $fx['videoLesson']->id]))
        ->assertOk()
        ->assertSee('Không thể tải video bài học');

    $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertNotFound();
});

test('text lesson returns 404 on media-url endpoint and renders text content cleanly', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    $this->actingAs($student)
        ->get(route('learning.lessons.show', [$fx['course'], $fx['textLesson']->id]))
        ->assertOk()
        ->assertSee('Bài học văn bản')
        ->assertSee('Nội dung văn bản bài đọc.');

    $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['textLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertNotFound();
});

test('authorized learner can download PDF attachment and stale revision on media-url returns 409', function (): void {
    Storage::fake('local');
    $fx = LearningFixture::publishedCourseWithVideo('local');
    $student = User::factory()->create();
    LearningFixture::grantAccess($fx['course'], $student);

    $pdfResponse = $this->actingAs($student)
        ->get(route('learning.lessons.documents.show', [$fx['course'], $fx['videoLesson']->id, $fx['documentAsset']->id]));

    $pdfResponse->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Publish a newer revision so old revision_id becomes stale
    $newRevision = CourseRevision::factory()->for($fx['course'])->create([
        'version_no' => 2,
        'source_edit_version' => 2,
        'title' => 'Khóa học Laravel thực chiến v2',
        'category_id' => $fx['course']->category_id,
        'content_snapshot' => $fx['revision']->content_snapshot,
    ]);
    $fx['course']->forceFill(['published_revision_id' => $newRevision->id])->saveOrFail();

    $this->actingAs($student)
        ->postJson(route('learning.lessons.media-url', [$fx['course'], $fx['videoLesson']->id]), [
            'revision_id' => $fx['revision']->id,
        ])
        ->assertStatus(409)
        ->assertJsonPath('current_revision_id', $newRevision->id);
});
