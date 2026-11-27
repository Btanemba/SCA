<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorChallengeController
{
    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect(backpack_url('login'));
        }
        if ($this->twoFactor->isEnabled($user)) {
            return redirect()->route('backpack.two-factor.challenge');
        }
        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => $this->twoFactor->generateSecret()])->save();
        }

        return response()->view('auth.two-factor', [
            'mode' => 'setup',
            'qrCode' => $this->twoFactor->qrCodeDataUri($user),
            'secret' => $user->two_factor_secret,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function enroll(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect(backpack_url('login'));
        }
        if ($this->twoFactor->isEnabled($user)) {
            return redirect()->route('backpack.two-factor.challenge');
        }

        $request->validate(['code' => ['required', 'digits:6']]);
        if (! $user->two_factor_secret || ! $this->twoFactor->verifyTotp($user->two_factor_secret, $request->string('code')->toString())) {
            return back()->withErrors(['code' => 'That code could not be verified. Try the current code from your authenticator app.']);
        }

        $recoveryCodes = $this->twoFactor->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => $this->twoFactor->hashRecoveryCodes($recoveryCodes),
        ])->save();

        $this->completeLogin($request, $user);
        $request->session()->flash(TwoFactorAuthentication::RECOVERY_CODES, $recoveryCodes);

        return redirect()->route('backpack.two-factor.recovery');
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect(backpack_url('login'));
        }
        if (! $this->twoFactor->isEnabled($user)) {
            return redirect()->route('backpack.two-factor.setup');
        }

        return response()->view('auth.two-factor', ['mode' => 'challenge'])
            ->header('Cache-Control', 'private, no-store');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect(backpack_url('login'));
        }
        if (! $this->twoFactor->isEnabled($user)) {
            return redirect()->route('backpack.two-factor.setup');
        }

        $request->validate(['code' => ['required', 'string', 'max:32']]);
        $code = $request->string('code')->toString();
        $valid = $this->twoFactor->verifyTotp($user->two_factor_secret, $code);
        if (! $valid) {
            $valid = $this->twoFactor->consumeRecoveryCode($user, $code);
            if ($valid) {
                $this->twoFactor->revokeTrustedDevices($user);
                $user->forceFill([
                    'two_factor_secret' => null,
                    'two_factor_enabled_at' => null,
                    'two_factor_recovery_codes' => null,
                ])->save();

                return redirect()->route('backpack.two-factor.setup')
                    ->with('status', 'Recovery code accepted. Set up your authenticator again to finish signing in.');
            }
        }
        if (! $valid) {
            return back()->withErrors(['code' => 'That code could not be verified. Try again or use a recovery code.']);
        }

        $remember = (bool) $request->session()->get(TwoFactorAuthentication::REMEMBER, false);
        $this->completeLogin($request, $user, $remember);
        if ($request->boolean('trust_device')) {
            $token = $this->twoFactor->trustDevice($user, $request);
            Cookie::queue(cookie(
                TwoFactorAuthentication::TRUSTED_DEVICE_COOKIE,
                $token,
                TwoFactorAuthentication::TRUSTED_DEVICE_DAYS * 24 * 60,
                '/',
                config('session.domain'),
                (bool) config('session.secure') || app()->isProduction(),
                true,
                false,
                'lax'
            ));
        }

        return redirect()->intended(backpack_url('dashboard'));
    }

    public function recoveryCodes(Request $request): Response|RedirectResponse
    {
        $user = backpack_auth()->user();
        if (! $user || ! $this->twoFactor->isVerifiedForSession($user, $request)) {
            abort(403);
        }

        $codes = $request->session()->get(TwoFactorAuthentication::RECOVERY_CODES);
        if (! is_array($codes)) {
            return redirect()->intended(backpack_url('dashboard'));
        }

        return response()->view('auth.two-factor-recovery', ['codes' => $codes])
            ->header('Cache-Control', 'private, no-store');
    }

    public function finishRecoveryCodes(Request $request): RedirectResponse
    {
        $user = backpack_auth()->user();
        if (! $user || ! $this->twoFactor->isVerifiedForSession($user, $request)) {
            abort(403);
        }

        $request->session()->forget(TwoFactorAuthentication::RECOVERY_CODES);

        return redirect()->intended(backpack_url('dashboard'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        backpack_auth()->logout();
        $request->session()->forget([
            TwoFactorAuthentication::PENDING_USER_ID,
            TwoFactorAuthentication::PENDING_AT,
            TwoFactorAuthentication::REMEMBER,
            TwoFactorAuthentication::VERIFIED_USER_ID,
            TwoFactorAuthentication::VERIFIED_FACTOR_KEY,
        ]);

        return redirect(backpack_url('login'));
    }

    private function pendingUser(Request $request): ?User
    {
        $pendingAt = (int) $request->session()->get(TwoFactorAuthentication::PENDING_AT, 0);
        if ($pendingAt < now()->subMinutes(10)->timestamp) {
            $request->session()->forget([
                TwoFactorAuthentication::PENDING_USER_ID,
                TwoFactorAuthentication::PENDING_AT,
                TwoFactorAuthentication::REMEMBER,
                TwoFactorAuthentication::VERIFIED_USER_ID,
                TwoFactorAuthentication::VERIFIED_FACTOR_KEY,
            ]);

            return null;
        }

        $user = User::find($request->session()->get(TwoFactorAuthentication::PENDING_USER_ID));
        if (! $user || ! $this->twoFactor->isRequired($user)) {
            return null;
        }

        return $user;
    }

    private function completeLogin(Request $request, User $user, bool $remember = false): void
    {
        $request->session()->forget([
            TwoFactorAuthentication::PENDING_USER_ID,
            TwoFactorAuthentication::PENDING_AT,
            TwoFactorAuthentication::REMEMBER,
            TwoFactorAuthentication::VERIFIED_USER_ID,
            TwoFactorAuthentication::VERIFIED_FACTOR_KEY,
        ]);
        backpack_auth()->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put([
            TwoFactorAuthentication::VERIFIED_USER_ID => (string) $user->getAuthIdentifier(),
            TwoFactorAuthentication::VERIFIED_FACTOR_KEY => $this->twoFactor->sessionFactorKey($user),
        ]);
    }
}
