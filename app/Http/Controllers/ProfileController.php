<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use App\Services\ManageOwnAccount;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ManageOwnAccount $accounts,
    ) {}

    public function edit(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $settingsUrl = $this->accounts->settingsUrl($user);

        if ($settingsUrl !== route('profile.edit')) {
            return redirect()->to($settingsUrl);
        }

        return view('account.edit', ['user' => $user]);
    }

    public function editInstructor(Request $request): View
    {
        return view('instructor.profile.edit', ['user' => $request->user()]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->accounts->updateProfile(
            $user,
            $request->safe()->except('avatar'),
            $request->file('avatar'),
        );

        return redirect()->to($this->accounts->settingsUrl($user))
            ->with('status', 'Đã cập nhật hồ sơ.');
    }

    public function updatePassword(ChangePasswordRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->accounts->changePassword(
            $user,
            $request->validated('current_password'),
            $request->validated('password'),
            $request->session()->getId(),
        );

        // The Filament panels compare this stored hash and would sign the user out of this session.
        $request->session()->forget('password_hash_'.Auth::getDefaultDriver());
        $request->session()->regenerate();

        return redirect()->to($this->accounts->settingsUrl($user))
            ->with('status', 'Đã đổi mật khẩu.');
    }

    public function avatar(Request $request): StreamedResponse
    {
        return $this->accounts->streamAvatar($request->user());
    }
}
