<?php

namespace App\Http\Controllers\Admin;

use App\Services\TwoFactorAuthentication;
use Backpack\CRUD\app\Http\Controllers\Auth\LoginController as BackpackBaseLoginController;
use Illuminate\Http\Request;

class BackpackLoginController extends BackpackBaseLoginController
{
    public function login(Request $request)
    {
        $this->validateLogin($request);

        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        $credentials = $this->credentials($request);
        if (! $this->guard()->validate($credentials)) {
            $this->incrementLoginAttempts($request);

            return $this->sendFailedLoginResponse($request);
        }

        $userModel = config('backpack.base.user_model_fqn');
        $user = (new $userModel())->newQuery()
            ->where($this->username(), $credentials[$this->username()])
            ->first();
        if (! $user) {
            $this->incrementLoginAttempts($request);

            return $this->sendFailedLoginResponse($request);
        }

        $this->clearLoginAttempts($request);
        $request->session()->forget([
            TwoFactorAuthentication::PENDING_USER_ID,
            TwoFactorAuthentication::PENDING_AT,
            TwoFactorAuthentication::REMEMBER,
            TwoFactorAuthentication::VERIFIED_USER_ID,
            TwoFactorAuthentication::VERIFIED_FACTOR_KEY,
        ]);

        $twoFactor = app(TwoFactorAuthentication::class);
        if ($twoFactor->isRequired($user)) {
            if ($twoFactor->isEnabled($user) && $twoFactor->hasTrustedDevice($user, $request)) {
                $this->guard()->login($user, $request->filled('remember'));
                $response = $this->sendLoginResponse($request);
                $request->session()->put([
                    TwoFactorAuthentication::VERIFIED_USER_ID => (string) $user->getAuthIdentifier(),
                    TwoFactorAuthentication::VERIFIED_FACTOR_KEY => $twoFactor->sessionFactorKey($user),
                ]);

                return $response;
            }

            $request->session()->regenerate();
            $request->session()->put([
                TwoFactorAuthentication::PENDING_USER_ID => $user->getAuthIdentifier(),
                TwoFactorAuthentication::PENDING_AT => now()->timestamp,
                TwoFactorAuthentication::REMEMBER => $request->boolean('remember'),
            ]);

            return redirect()->route(
                $twoFactor->isEnabled($user)
                    ? 'backpack.two-factor.challenge'
                    : 'backpack.two-factor.setup'
            );
        }

        $this->guard()->login($user, $request->filled('remember'));

        return $this->sendLoginResponse($request);
    }
}
