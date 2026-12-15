<?php

namespace App\Http\Requests;

use App\Models\Course;
use App\Models\Review;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveCourseReviewRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $comment = $this->input('comment');

        if (is_string($comment)) {
            $trimmedComment = trim($comment);
            $this->merge(['comment' => $trimmedComment !== '' ? $trimmedComment : null]);
        }
    }

    public function authorize(): bool
    {
        $review = $this->route('review');
        if ($review instanceof Review) {
            return Gate::allows('updateOwn', $review);
        }

        $course = $this->route('course');

        return $course instanceof Course && Gate::allows('create', [Review::class, $course]);
    }

    /** @return array{rating: list<string>, comment: list<string|Closure>} */
    public function rules(): array
    {
        return [
            'rating' => ['bail', 'required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 65535) {
                    $fail('Nhận xét quá dài. Vui lòng viết ngắn hơn.');
                }
            }],
        ];
    }

    public function getRedirectUrl(): string
    {
        $course = $this->route('course') ?? $this->route('review')?->enrollment?->course;

        return route('catalog.courses.show', $course).'#panel-reviews';
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'rating.required' => 'Vui lòng chọn số sao đánh giá.',
            'rating.integer' => 'Số sao phải là số nguyên từ 1 đến 5.',
            'rating.between' => 'Số sao phải từ 1 đến 5.',
            'comment.string' => 'Nhận xét phải là văn bản.',
        ];
    }
}
