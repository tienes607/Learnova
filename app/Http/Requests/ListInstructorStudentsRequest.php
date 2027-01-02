<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListInstructorStudentsRequest extends FormRequest
{
    protected $redirectRoute = 'instructor.students.index';

    public function authorize(): bool
    {
        return $this->user('web')?->can('viewAnyAsInstructor', Course::class) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'course_id' => [
                'nullable',
                'integer',
                Rule::exists('courses', 'id')->where('instructor_id', $this->user('web')->getKey())->whereNull('deleted_at'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'q.string' => 'Từ khóa tìm kiếm không hợp lệ.',
            'q.max' => 'Từ khóa tìm kiếm tối đa 100 ký tự.',
            'course_id.integer' => 'Khóa học lọc không hợp lệ.',
            'course_id.exists' => 'Khóa học lọc không tồn tại.',
        ];
    }

    /** @return array{q: ?string, course_id: ?int} */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'q' => $validated['q'] ?? null,
            'course_id' => isset($validated['course_id']) ? (int) $validated['course_id'] : null,
        ];
    }
}
