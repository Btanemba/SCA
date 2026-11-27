<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class CompleteRegistrationController extends Controller
{
    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    public function show(Request $request, string $token)
    {
        return view('auth.complete-registration', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $requiresTwoFactor = false;
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($request, &$requiresTwoFactor) {
                // Opening the emailed link is itself proof the address belongs to them.
                $user->forceFill([
                    'password' => $password,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));

                if ($this->twoFactor->isRequired($user)) {
                    $requiresTwoFactor = true;
                    backpack_auth()->logout();
                    Auth::logout();
                    $request->session()->forget([
                        TwoFactorAuthentication::VERIFIED_USER_ID,
                        TwoFactorAuthentication::VERIFIED_FACTOR_KEY,
                    ]);
                    $request->session()->put([
                        TwoFactorAuthentication::PENDING_USER_ID => $user->getAuthIdentifier(),
                        TwoFactorAuthentication::PENDING_AT => now()->timestamp,
                        TwoFactorAuthentication::REMEMBER => false,
                    ]);
                } else {
                    Auth::login($user);
                }
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => __($status)]);
        }

        $request->session()->regenerate();

        if ($requiresTwoFactor) {
            $user = User::where('email', $request->input('email'))->firstOrFail();

            return redirect()->route(
                $this->twoFactor->isEnabled($user)
                    ? 'backpack.two-factor.challenge'
                    : 'backpack.two-factor.setup'
            );
        }

        return redirect(backpack_url('dashboard'))
            ->with('success', 'Your registration is complete.');
    }
}
