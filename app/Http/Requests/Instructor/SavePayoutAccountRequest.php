<?php

namespace App\Http\Requests\Instructor;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class SavePayoutAccountRequest extends FormRequest
{
    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'payoutAccount';

    public function authorize(): bool
    {
        $user = $this->user('web');

        return $user instanceof User && $user->hasPermission('payouts.receive');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'bank_name' => is_string($this->input('bank_name')) ? trim($this->input('bank_name')) : $this->input('bank_name'),
            'account_number' => is_string($this->input('account_number')) ? trim($this->input('account_number')) : $this->input('account_number'),
            'account_holder' => is_string($this->input('account_holder')) ? trim($this->input('account_holder')) : $this->input('account_holder'),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{1,100}$/D'],
            'account_holder' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'bank_name' => 'ngân hàng nhận',
            'account_number' => 'số tài khoản nhận',
            'account_holder' => 'tên chủ tài khoản',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_number.regex' => 'Số tài khoản nhận chỉ được chứa chữ số (tối đa 100 chữ số).',
        ];
    }
}
