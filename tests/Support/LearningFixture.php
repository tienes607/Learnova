<?php

namespace Tests\Support;

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LearningFixture
{
    /**
     * Create a realistic published course with real sections, video & text lessons, managed assets, and immutable CourseRevision snapshot.
     *
     * @param  array<string, mixed>  $courseAttrs
     * @return array{
     *     course: Course,
     *     revision: CourseRevision,
     *     section: Section,
     *     videoLesson: Lesson,
     *     textLesson: Lesson,
     *     videoAsset: LessonAsset,
     *     documentAsset: LessonAsset
     * }
     */
    public static function publishedCourseWithVideo(
        string $disk = 'local',
        bool $seedFiles = true,
        array $courseAttrs = [],
    ): array {
        $publishedTitle = $courseAttrs['published_title'] ?? 'Khóa học Laravel thực chiến';
        $finalStatus = $courseAttrs['final_status'] ?? 'published';
        unset($courseAttrs['published_title'], $courseAttrs['final_status']);

        $course = Course::factory()->create(array_merge([
            'title' => 'Tiêu đề bản nháp nội bộ',
            'price' => '0',
            'sale_price' => null,
            'status' => 'draft',
            'level' => 'beginner',
        ], $courseAttrs));

        $section = Section::factory()->for($course)->create([
            'title' => 'Chương nền tảng',
            'order_index' => 1,
        ]);

        $videoLesson = Lesson::factory()->for($section)->create([
            'course_id' => $course->id,
            'title' => 'Bài 1: Giới thiệu kiến trúc',
            'content' => 'Nội dung tóm tắt của bài giảng video.',
            'media_type' => 'video',
            'duration' => 18,
            'order_index' => 1,
        ]);

        $textLesson = Lesson::factory()->for($section)->create([
            'course_id' => $course->id,
            'title' => 'Bài 2: Tài liệu tổng hợp',
            'content' => 'Nội dung văn bản bài đọc.',
            'media_type' => 'text',
            'duration' => 10,
            'order_index' => 2,
        ]);

        $videoKey = 'lesson-assets/'.$course->id.'/video/'.Str::lower(Str::random(40)).'.mp4';
        $videoBytes = self::sampleMp4Bytes(2048);
        $docKey = 'lesson-assets/'.$course->id.'/document/'.Str::lower(Str::random(40)).'.pdf';
        $docBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

        if ($seedFiles) {
            Storage::disk($disk)->put($videoKey, $videoBytes);
            Storage::disk($disk)->put($docKey, $docBytes);
        }

        $videoAsset = new LessonAsset;
        $videoAsset->forceFill([
            'lesson_id' => $videoLesson->id,
            'kind' => 'video',
            'storage_disk' => $disk,
            'object_key' => $videoKey,
            'object_version' => $disk === 'lesson_assets_s3' ? 's3-ver-001' : null,
            'original_name' => 'bai-giang-01.mp4',
            'mime_type' => 'video/mp4',
            'size_bytes' => strlen($videoBytes),
            'sha256' => hash('sha256', $videoBytes),
            'order_index' => 1,
        ])->saveOrFail();

        $documentAsset = new LessonAsset;
        $documentAsset->forceFill([
            'lesson_id' => $videoLesson->id,
            'kind' => 'document',
            'storage_disk' => $disk,
            'object_key' => $docKey,
            'object_version' => $disk === 'lesson_assets_s3' ? 's3-doc-ver-001' : null,
            'original_name' => 'slide-bai-01.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($docBytes),
            'sha256' => hash('sha256', $docBytes),
            'order_index' => 2,
        ])->saveOrFail();

        $snapshot = self::buildSnapshot($course, [$section], [$videoLesson, $textLesson], [$videoAsset, $documentAsset]);

        $revision = CourseRevision::factory()->for($course)->create([
            'version_no' => 1,
            'source_edit_version' => 1,
            'title' => $publishedTitle,
            'category_id' => $course->category_id,
            'level' => $course->level,
            'thumbnail' => null,
            'content_snapshot' => $snapshot,
        ]);

        $course->forceFill([
            'status' => $finalStatus,
            'published_revision_id' => $revision->id,
            'published_at' => now(),
        ])->saveOrFail();

        return [
            'course' => $course->fresh(['instructor', 'publishedRevision']),
            'revision' => $revision->fresh(),
            'section' => $section,
            'videoLesson' => $videoLesson,
            'textLesson' => $textLesson,
            'videoAsset' => $videoAsset,
            'documentAsset' => $documentAsset,
        ];
    }

    /**
     * @param  list<Section>  $sections
     * @param  list<Lesson>  $lessons
     * @param  list<LessonAsset>  $assets
     * @return array<string, mixed>
     */
    public static function buildSnapshot(Course $course, array $sections, array $lessons, array $assets): array
    {
        $assetsByLesson = [];
        foreach ($assets as $asset) {
            $assetsByLesson[$asset->lesson_id][] = [
                'asset_id' => (string) $asset->id,
                'kind' => $asset->kind,
                'storage_disk' => $asset->storage_disk,
                'object_key' => $asset->object_key,
                'object_version' => $asset->object_version,
                'original_name' => $asset->original_name,
                'mime_type' => $asset->mime_type,
                'size_bytes' => $asset->size_bytes,
                'sha256' => $asset->sha256,
                'order_index' => $asset->order_index,
            ];
        }

        $lessonsBySection = [];
        foreach ($lessons as $lesson) {
            $lessonsBySection[$lesson->section_id][] = [
                'lesson_id' => (string) $lesson->id,
                'title' => $lesson->title,
                'content' => $lesson->content,
                'media_type' => $lesson->media_type,
                'duration' => $lesson->duration,
                'order_index' => $lesson->order_index,
                'assets' => $assetsByLesson[$lesson->id] ?? [],
            ];
        }

        return [
            'schema_version' => 1,
            'short_description' => $course->short_description,
            'description' => $course->description,
            'objectives' => $course->objectives,
            'prerequisites' => $course->prerequisites,
            'sections' => array_map(static fn (Section $section): array => [
                'section_id' => (string) $section->id,
                'title' => $section->title,
                'description' => $section->description,
                'order_index' => $section->order_index,
                'lessons' => $lessonsBySection[$section->id] ?? [],
            ], $sections),
        ];
    }

    public static function grantAccess(
        Course $course,
        User $learner,
        bool $revoked = false,
        ?User $revoker = null,
    ): Enrollment {
        $enrollment = new Enrollment;
        $enrollment->forceFill([
            'user_id' => $learner->id,
            'course_id' => $course->id,
            'enrolled_at' => now()->subDays(2),
        ])->saveOrFail();

        $grant = new EnrollmentGrant;
        $grant->forceFill([
            'enrollment_id' => $enrollment->id,
            'payment_id' => null,
            'source' => 'free',
            'source_key' => 'test-learning-'.$enrollment->id.'-'.Str::random(8),
            'granted_at' => now()->subDays(2),
            'granted_revision_id' => $course->published_revision_id,
            'revoked_at' => $revoked ? now()->subHour() : null,
            'revoked_by' => $revoked ? ($revoker?->id ?? User::factory()->admin()->create()->id) : null,
            'revocation_reason' => $revoked ? 'Thu hồi quyền học trong kiểm thử.' : null,
        ])->saveOrFail();

        return $enrollment->fresh('grant');
    }

    public static function sampleMp4Bytes(int $size = 2048): string
    {
        $header = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";
        $bodyLength = max(0, $size - strlen($header));
        $body = '';
        for ($i = 0; $i < $bodyLength; $i++) {
            $body .= chr(65 + ($i % 26));
        }

        return $header.$body;
    }
}
