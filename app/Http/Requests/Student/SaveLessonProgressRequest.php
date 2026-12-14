<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

class SaveLessonProgressRequest extends FormRequest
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
            'revision_id' => ['required', 'integer', 'min:1'],
            'position_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'revision_id.required' => 'Thiếu thông tin phiên bản khóa học.',
            'revision_id.integer' => 'Phiên bản khóa học không hợp lệ.',
            'position_seconds.required' => 'Thiếu vị trí phát video.',
            'position_seconds.integer' => 'Vị trí phát video phải là số nguyên không âm.',
            'position_seconds.min' => 'Vị trí phát video không được âm.',
            'position_seconds.max' => 'Vị trí phát video vượt quá giới hạn cho phép.',
        ];
    }
}
