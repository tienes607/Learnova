<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReceiveMomoNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        if (! $this->isJson()) {
            return [];
        }

        // MoMo signs the original values, including empty strings and whitespace.
        $payload = json_decode($this->getContent(), true, flags: JSON_BIGINT_AS_STRING);

        return is_array($payload) ? $payload : [];
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'partnerCode' => ['required', 'string', 'max:50'],
            'orderId' => ['required', 'string', 'max:200'],
            'requestId' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'integer', 'min:1'],
            'orderInfo' => ['present', 'string', 'max:255'],
            'orderType' => ['required', 'in:momo_wallet'],
            'transId' => ['required', 'integer', 'min:0'],
            'resultCode' => ['required', 'integer', 'min:0'],
            'message' => ['present', 'string', 'max:1000'],
            'payType' => ['present', 'string', 'max:50'],
            'responseTime' => ['required', 'integer', 'min:1'],
            'extraData' => ['present', 'string', 'max:1000'],
            'signature' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/i'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['message' => 'Invalid MoMo notification.'], 422));
    }
}
