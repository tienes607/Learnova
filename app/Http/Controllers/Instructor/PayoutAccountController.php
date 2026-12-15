<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\SavePayoutAccountRequest;
use App\Models\User;
use App\Services\InstructorPayoutAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PayoutAccountController extends Controller
{
    public function __construct(
        private InstructorPayoutAccount $accounts,
    ) {}

    public function update(SavePayoutAccountRequest $request): RedirectResponse
    {
        /** @var User $instructor */
        $instructor = $request->user('web');

        /** @var array{bank_name: string, account_number: string, account_holder: string} $data */
        $data = $request->validated();

        $this->accounts->save($instructor, $data);

        return redirect()->route('instructor.courses.index')
            ->with('status', 'Đã lưu tài khoản nhận tiền.');
    }

    public function activateDemoWallet(Request $request): RedirectResponse
    {
        $instructor = $request->user('web');

        abort_unless(
            $instructor instanceof User
            && $instructor->hasPermission('payouts.receive'),
            403,
        );

        $this->accounts->activateDemoWallet($instructor);

        return to_route($request->input('return_to') === 'payouts' ? 'instructor.payouts.index' : 'instructor.courses.index')
            ->with('status', 'Đã kích hoạt ví demo.');
    }
}
