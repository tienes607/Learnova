<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToRetrieveMetadata;

class CoursePublicationValidator
{
    private const MISSING_CONTENT = 'Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.';

    private const UNSUPPORTED_PRICE = 'Giá thực trả phải bằng 0 (miễn phí) hoặc từ 5.000 đến 1.000.000.000 đồng để thanh toán qua VNPAY.';

    public function assertPublishablePricing(Course $course): void
    {
        $this->assertValidPricing($course);

        if ($course->effective_price !== '0.00' && ! VnpayGateway::supportsAmount($course->effective_price)) {
            throw new InvalidArgumentException(self::UNSUPPORTED_PRICE);
        }
    }

    public function validateLivePriceChange(Course $course, string $prefix = ''): void
    {
        if ($course->status !== 'published' || ! $course->isDirty(['price', 'sale_price'])) {
            return;
        }

        try {
            $this->assertPublishablePricing($course);
        } catch (InvalidArgumentException $exception) {
            $field = $course->sale_price === null ? 'price' : 'sale_price';
            throw ValidationException::withMessages([$prefix.$field => $exception->getMessage()]);
        }
    }

    public function assertValidPricing(Course $course): void
    {
        if ($course->currency !== 'VND' || ! preg_match('/^\d{1,17}\.00$/D', $course->price ?? '')) {
            throw new InvalidArgumentException('Giá khóa học không hợp lệ.');
        }

        $sale = $course->sale_price;
        if ($sale !== null && (! preg_match('/^[1-9]\d{0,16}\.00$/D', $sale)
            || (int) Str::before($sale, '.') >= (int) Str::before($course->price, '.'))) {
            throw new InvalidArgumentException('Giá khuyến mãi khóa học không hợp lệ.');
        }
    }

    public function assertContentReady(mixed $snapshot): void
    {
        $sections = $snapshot['sections'] ?? null;
        if (! is_array($sections) || ! array_is_list($sections) || $sections === []) {
            throw new InvalidArgumentException(self::MISSING_CONTENT);
        }

        foreach ($sections as $section) {
            $lessons = $section['lessons'] ?? null;
            if (isset($section['archived_at']) || ! is_array($lessons) || ! array_is_list($lessons) || $lessons === []) {
                throw new InvalidArgumentException(self::MISSING_CONTENT);
            }

            foreach ($lessons as $lesson) {
                $ready = match ($lesson['media_type'] ?? null) {
                    'text' => self::lessonText($lesson['content'] ?? null) !== '',
                    'video' => $this->hasVideo($lesson['assets'] ?? null),
                    default => false,
                };

                if (! $ready || isset($lesson['archived_at'])) {
                    throw new InvalidArgumentException(self::MISSING_CONTENT);
                }
            }
        }
    }

    public static function lessonText(mixed $content): string
    {
        return is_string($content) ? Str::trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }

    private function hasVideo(mixed $assets): bool
    {
        if (! is_array($assets)) {
            return false;
        }

        foreach ($assets as $asset) {
            $disk = $asset['storage_disk'] ?? null;
            $key = $asset['object_key'] ?? null;
            if (($asset['kind'] ?? null) !== 'video' || isset($asset['archived_at'])
                || ! is_string($disk) || blank($disk) || ! is_string($key) || blank($key)
                || ! is_int($asset['size_bytes'] ?? null) || $asset['size_bytes'] <= 0) {
                continue;
            }

            try {
                if (Storage::disk($disk)->size($key) === $asset['size_bytes']) {
                    return true;
                }
            } catch (UnableToRetrieveMetadata) {
                continue;
            } catch (FilesystemException|InvalidArgumentException $exception) {
                report($exception);

                throw new InvalidArgumentException('Không thể kiểm tra tệp video. Vui lòng thử lại sau.', previous: $exception);
            }
        }

        return false;
    }
}
