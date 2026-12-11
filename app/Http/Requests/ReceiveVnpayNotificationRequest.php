<?php

namespace App\Http\Requests;

use App\VnpayAcknowledgement;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReceiveVnpayNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array{fields?: array<string, string>} */
    public function validationData(): array
    {
        // Verify the original query values before Laravel's string normalization.
        $fields = [];
        foreach (explode('&', (string) $this->server('QUERY_STRING')) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            if (! str_starts_with($key, 'vnp_')) {
                continue;
            }

            if (! preg_match('/\Avnp_[A-Za-z0-9]+\z/', $key) || isset($fields[$key])) {
                return [];
            }

            $fields[$key] = urldecode($value);
        }

        return ['fields' => $fields];
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'fields' => ['required', 'array'],
            'fields.*' => ['string', 'max:1024', 'encoding:UTF-8'],
            'fields.vnp_TmnCode' => ['required', 'alpha_num:ascii', 'size:8'],
            'fields.vnp_TxnRef' => ['required', 'alpha_num:ascii', 'max:100'],
            'fields.vnp_OrderInfo' => ['required', 'string', 'max:255'],
            'fields.vnp_BankCode' => ['required', 'alpha_num:ascii', 'min:3', 'max:20'],
            'fields.vnp_Amount' => ['required', 'regex:/\A[0-9]{1,12}\z/'],
            'fields.vnp_TransactionNo' => ['required', 'regex:/\A[0-9]{1,15}\z/'],
            'fields.vnp_ResponseCode' => ['required', 'regex:/\A[0-9]{2}\z/'],
            'fields.vnp_TransactionStatus' => ['required', 'regex:/\A[0-9]{2}\z/'],
            'fields.vnp_SecureHash' => ['required', 'regex:/\A[0-9a-f]{128}\z/i'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(VnpayAcknowledgement::InvalidRequest->response());
    }
}
