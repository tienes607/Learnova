<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DemoWallet;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class InstructorPayoutAccount
{
    public function activateDemoWallet(User $actor): DemoWallet
    {
        return DB::transaction(function () use ($actor): DemoWallet {
            $instructor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            abort_unless(Payment::usesSandbox() && $instructor->hasPermission('payouts.receive'), 403);

            return $instructor->demoWallet ?? $instructor->demoWallet()->forceCreate(['code' => 'GV-DEMO-'.$instructor->id]);
        });
    }

    /** @param array{bank_name: string, account_number: string, account_holder: string} $data */
    public function save(User $actor, array $data): void
    {
        DB::transaction(function () use ($actor, $data): void {
            $instructor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            abort_unless($instructor->hasPermission('payouts.receive'), 403);

            $recipient = Validator::make($data, [
                'bank_name' => ['required', 'string', 'max:100'],
                'account_number' => ['required', 'string', 'regex:/^[0-9]{1,100}$/D'],
                'account_holder' => ['required', 'string', 'max:100'],
            ])->validate();

            $previous = $instructor->payout_account;
            $recipient = array_map('trim', $recipient);
            $instructor->pending_payout_account = null;

            if (isset($previous['registration_id']) && array_diff_assoc($recipient, $previous) === []) {
                $instructor->saveOrFail();

                return;
            }

            $recipient['registration_id'] = (string) Str::uuid();
            $instructor->payout_account = $recipient;
            $instructor->saveOrFail();
            AuditLog::query()->forceCreate([
                'actor_id' => $instructor->id,
                'subject_user_id' => $instructor->id,
                'action' => 'payout_account.saved',
                'idempotency_key' => 'payout-account-'.$recipient['registration_id'],
                'correlation_key' => $recipient['registration_id'],
                'reason' => 'Giảng viên lưu tài khoản tại '.$recipient['bank_name'].' (số cuối '.substr($recipient['account_number'], -4).').',
                'before_data' => $previous ? $this->auditDetails($previous) : null,
                'after_data' => $this->auditDetails($recipient),
                'occurred_at' => now(),
            ]);
        });
    }

    /** @param array{bank_name: string, account_number: string, registration_id: string} $recipient
     * @return array{bank_name: string, account_last_four: string, registration_id: string}
     */
    private function auditDetails(array $recipient): array
    {
        return [
            'bank_name' => $recipient['bank_name'],
            'account_last_four' => substr($recipient['account_number'], -4),
            'registration_id' => $recipient['registration_id'],
        ];
    }
}
