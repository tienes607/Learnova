<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

class CompleteLessonRequest extends FormRequest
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
            'watched_seconds' => ['nullable', 'numeric', 'min:0', 'max:86400'],
            'duration_seconds' => ['nullable', 'numeric', 'gt:0', 'max:86400'],
            'video_ended' => ['nullable', 'boolean'],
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
            'watched_seconds.numeric' => 'Thời lượng đã xem video không hợp lệ.',
            'watched_seconds.min' => 'Thời lượng đã xem video không được âm.',
            'watched_seconds.max' => 'Thời lượng đã xem video vượt quá giới hạn cho phép.',
            'duration_seconds.numeric' => 'Tổng thời lượng video không hợp lệ.',
            'duration_seconds.gt' => 'Tổng thời lượng video phải lớn hơn 0.',
            'duration_seconds.max' => 'Tổng thời lượng video vượt quá giới hạn cho phép.',
            'video_ended.boolean' => 'Trạng thái kết thúc video không hợp lệ.',
        ];
    }
}
