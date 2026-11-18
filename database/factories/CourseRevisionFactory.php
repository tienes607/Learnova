<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CourseRevision> */
class CourseRevisionFactory extends Factory
{
    protected $model = CourseRevision::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'version_no' => fn (array $attributes): int => ((int) CourseRevision::where('course_id', $attributes['course_id'])->max('version_no')) + 1,
            'source_edit_version' => fn (array $attributes): int => Course::findOrFail($attributes['course_id'])->content_version,
            'title' => fn (array $attributes): string => Course::findOrFail($attributes['course_id'])->title,
            'category_id' => fn (array $attributes): int => Course::findOrFail($attributes['course_id'])->category_id,
            'level' => fn (array $attributes): ?string => Course::findOrFail($attributes['course_id'])->level,
            'content_snapshot' => ['schema_version' => 1, 'short_description' => null, 'description' => null, 'objectives' => null, 'prerequisites' => null, 'sections' => []],
            'snapshot_hash' => fn (array $attributes): string => self::snapshotHash($attributes),
            'created_by' => fn (array $attributes): int => Course::findOrFail($attributes['course_id'])->instructor_id,
        ];
    }

    /** @param array<string, mixed> $attributes */
    public static function snapshotHash(array $attributes): string
    {
        $envelope = [
            'title' => $attributes['title'],
            'category_id' => (string) $attributes['category_id'],
            'level' => $attributes['level'] ?? null,
            'thumbnail' => $attributes['thumbnail'] ?? null,
            'content_snapshot' => $attributes['content_snapshot'],
        ];

        return hash('sha256', json_encode(self::canonical($envelope), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function canonical(mixed $value): mixed
    {
        if (is_float($value)) {
            throw new \InvalidArgumentException('Snapshot fixtures cannot contain floating point values.');
        }
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = self::canonical($item);
        }

        return $value;
    }
}
