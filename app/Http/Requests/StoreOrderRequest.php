<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function failedAuthorization(): never
    {
        $this->session()->put([
            'checkout.course_id' => $this->route('course')->getKey(),
            'url.intended' => $this->getRedirectUrl(),
        ]);

        throw new HttpResponseException(to_route('login'));
    }

    protected function getRedirectUrl(): string
    {
        return route('catalog.courses.show', $this->route('course'));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'checkout_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['checkout_key.*' => 'Yêu cầu mua không hợp lệ. Vui lòng thử lại.'];
    }
}
