<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Staff\AcceptStaffInvitation;
use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StaffInvitationController extends Controller
{
    use PasswordValidationRules;

    public function show(string $token): View
    {
        return view('livewire.auth.accept-invitation', [
            'token' => $token,
            'valid' => AcceptStaffInvitation::findByToken($token) !== null,
        ]);
    }

    public function store(Request $request, string $token, AcceptStaffInvitation $accept): RedirectResponse
    {
        $staff = AcceptStaffInvitation::findByToken($token);

        if ($staff === null) {
            return redirect()->route('staff-invitation.show', $token);
        }

        $validated = $request->validate(['password' => $this->passwordRules()]);

        $accept->handle($staff, $validated['password']);

        Auth::login($staff);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
