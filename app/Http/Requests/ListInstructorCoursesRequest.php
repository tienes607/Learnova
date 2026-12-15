<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListInstructorCoursesRequest extends FormRequest
{
    public const STATUSES = ['draft', 'published', 'unpublished'];

    public const REVIEW_STATUSES = ['pending', 'rejected'];

    public const SORTS = ['updated_desc', 'created_desc', 'title_asc', 'price_asc', 'price_desc'];

    public function authorize(): bool
    {
        Gate::authorize('viewAnyAsInstructor', Course::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'review_status' => ['nullable', 'string', Rule::in(self::REVIEW_STATUSES)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'sort' => ['nullable', 'string', Rule::in(self::SORTS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'q.max' => 'Từ khóa tìm kiếm tối đa 100 ký tự.',
            'status.in' => 'Trạng thái lọc không hợp lệ.',
            'review_status.in' => 'Trạng thái xét duyệt lọc không hợp lệ.',
            'category_id.integer' => 'Danh mục lọc không hợp lệ.',
            'category_id.exists' => 'Danh mục lọc không tồn tại.',
            'sort.in' => 'Tùy chọn sắp xếp không hợp lệ.',
        ];
    }

    /**
     * @return array{q: ?string, status: ?string, review_status: ?string, category_id: ?int, sort: string}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'q' => isset($validated['q']) && $validated['q'] !== '' ? (string) $validated['q'] : null,
            'status' => isset($validated['status']) ? (string) $validated['status'] : null,
            'review_status' => isset($validated['review_status']) ? (string) $validated['review_status'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'sort' => isset($validated['sort']) ? (string) $validated['sort'] : 'updated_desc',
        ];
    }
}
