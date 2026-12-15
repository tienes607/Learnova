<?php

namespace App\Http\Requests;

use App\Models\Course;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveCourseDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');
        Gate::authorize($course instanceof Course ? 'updateAsInstructor' : 'createAsInstructor', $course ?? Course::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $textBytes = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && strlen($value) > 65535) {
                $fail('Nội dung vượt giới hạn 65535 byte của cột TEXT.');
            }
        };

        $rules = [
            'title' => ['bail', 'required', 'string', 'max:255'],
            'category_id' => ['bail', 'required', 'integer', Rule::exists('categories', 'id')],
            'short_description' => ['bail', 'nullable', 'string', $textBytes],
            'description' => ['bail', 'nullable', 'string'],
            'objectives' => ['bail', 'nullable', 'string', $textBytes],
            'prerequisites' => ['bail', 'nullable', 'string', $textBytes],
            'level' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'price' => ['bail', 'required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,16})\z/'],
            'sale_price' => ['bail', 'nullable', 'string', 'regex:/\A[1-9][0-9]{0,16}\z/'],
            'thumbnail' => [
                'bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:'.config('course-basic.thumbnail_max_kb'),
            ],
            'content_version' => $this->route('course') instanceof Course
                ? ['required', 'integer', 'min:1', 'max:4294967295']
                : ['missing'],
        ];

        foreach ([
            'id', 'owner_id', 'instructor_id', 'slug', 'currency', 'status',
            'published_at', 'published_revision_id', 'blocked_at', 'blocked_by',
            'block_reason', 'deleted_at', 'created_at', 'updated_at',
            'thumbnail_path', 'thumbnail_disk',
        ] as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }

    /** @return array<int, Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('price') || $validator->errors()->has('sale_price')) {
                return;
            }

            $price = $this->input('price');
            $sale = $this->input('sale_price');
            if ($sale === null) {
                return;
            }

            if (strlen($sale) > strlen($price)
                || (strlen($sale) === strlen($price) && strcmp($sale, $price) >= 0)) {
                $validator->errors()->add('sale_price', 'Giá sale phải lớn hơn 0 và nhỏ hơn giá gốc.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tiêu đề khóa học.',
            'title.max' => 'Tiêu đề tối đa 255 ký tự.',
            'category_id.required' => 'Vui lòng chọn danh mục.',
            'category_id.exists' => 'Danh mục không tồn tại.',
            'price.required' => 'Vui lòng nhập giá VND.',
            'price.regex' => 'Giá phải là số nguyên đồng từ 0 đến 99999999999999999.',
            'sale_price.regex' => 'Giá sale phải là số nguyên đồng lớn hơn 0, tối đa 17 chữ số.',
            'level.in' => 'Cấp độ không hợp lệ.',
            'thumbnail.image' => 'Thumbnail phải là ảnh hợp lệ.',
            'thumbnail.mimes' => 'Chỉ chấp nhận JPEG, PNG hoặc WebP.',
            'thumbnail.max' => 'Thumbnail vượt dung lượng cho phép.',
            'content_version.required' => 'Thiếu phiên bản bản nháp; hãy tải lại trang.',
            '*.missing' => 'Không được gửi trường do hệ thống quản lý.',
        ];
    }
}
