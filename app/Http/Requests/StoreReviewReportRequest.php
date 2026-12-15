<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreReviewReportRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->errorBag = 'review-'.$this->route('review')->getKey();
    }

    public function authorize(): Response
    {
        return Gate::inspect('report', $this->route('review'));
    }

    public function getRedirectUrl(): string
    {
        $review = $this->route('review');

        return route('catalog.courses.show', $review->enrollment->course).'#review-'.$review->getKey();
    }

    /** @return array{reason: list<string|Closure>} */
    public function rules(): array
    {
        return [
            'reason' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen($value) > 65535) {
                    $fail('Lý do báo cáo quá dài. Vui lòng viết ngắn hơn.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Vui lòng nhập lý do báo cáo.',
            'reason.string' => 'Lý do báo cáo phải là văn bản.',
        ];
    }
}
