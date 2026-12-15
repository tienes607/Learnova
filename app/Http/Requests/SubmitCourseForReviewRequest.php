<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitCourseForReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'content_version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_version.required' => 'Thiếu thông tin phiên bản bản nháp khóa học. Vui lòng tải lại trang.',
            'content_version.integer' => 'Phiên bản bản nháp khóa học không hợp lệ.',
        ];
    }
}
