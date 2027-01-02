<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\ManageOwnAccount;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/\A\+?[0-9][0-9 .()\-]{6,}\z/'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];

        if ($this->user()?->role === User::ROLE_INSTRUCTOR) {
            $rules['bio'] = ['nullable', 'string', 'max:1000'];
            $rules['experience'] = ['nullable', 'string', 'max:2000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập họ và tên.',
            'name.max' => 'Họ và tên không được vượt quá 255 ký tự.',
            'phone.max' => 'Số điện thoại không được vượt quá 32 ký tự.',
            'phone.regex' => 'Số điện thoại không đúng định dạng.',
            'avatar.uploaded' => 'Không thể tải ảnh lên. Vui lòng chọn ảnh tối đa 2 MB.',
            'avatar.image' => 'Ảnh đại diện phải là tệp hình ảnh.',
            'avatar.mimes' => 'Ảnh đại diện phải có định dạng JPG, PNG hoặc WebP.',
            'avatar.max' => 'Ảnh đại diện không được vượt quá 2 MB.',
            'bio.max' => 'Tiểu sử không được vượt quá 1000 ký tự.',
            'experience.max' => 'Kinh nghiệm không được vượt quá 2000 ký tự.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return app(ManageOwnAccount::class)->settingsUrl($this->user());
    }
}
