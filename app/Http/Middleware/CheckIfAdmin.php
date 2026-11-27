<?php

namespace App\Http\Middleware;

use App\Models\Person;
use App\Services\TwoFactorAuthentication;
use Closure;

class CheckIfAdmin
{
    /**
     * Checked that the logged in user is an administrator.
     *
     * --------------
     * VERY IMPORTANT
     * --------------
     * If you have both regular users and admins inside the same table, change
     * the contents of this method to check that the logged in user
     * is an admin, and not a regular user.
     *
     * Additionally, in Laravel 7+, you should change app/Providers/RouteServiceProvider::HOME
     * which defines the route where a logged in user (but not admin) gets redirected
     * when trying to access an admin route. By default it's '/home' but Backpack
     * does not have a '/home' route, use something you've built for your users
     * (again - users, not admins).
     *
     * @param  ?\Illuminate\Contracts\Auth\Authenticatable  $user
     * @return bool
     */
    private function checkIfUserIsAdmin($user)
    {
        // return ($user->is_admin == 1);
        return true;
    }

    /**
     * Answer to unauthorized access request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    private function respondToUnauthorizedRequest($request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response(trans('backpack::base.unauthorized'), 401);
        } else {
            return redirect()->guest(backpack_url('login'));
        }
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (backpack_auth()->guest()) {
            return $this->respondToUnauthorizedRequest($request);
        }

        $user = backpack_user();
        $twoFactor = app(TwoFactorAuthentication::class);
        if ($twoFactor->isRequired($user) && ! $twoFactor->isVerifiedForSession($user, $request)) {
            backpack_auth()->logout();
            $request->session()->forget([
                TwoFactorAuthentication::VERIFIED_USER_ID,
                TwoFactorAuthentication::VERIFIED_FACTOR_KEY,
            ]);
            $request->session()->put([
                TwoFactorAuthentication::PENDING_USER_ID => $user->getAuthIdentifier(),
                TwoFactorAuthentication::PENDING_AT => now()->timestamp,
                TwoFactorAuthentication::REMEMBER => false,
            ]);

            return redirect()->route(
                $twoFactor->isEnabled($user)
                    ? 'backpack.two-factor.challenge'
                    : 'backpack.two-factor.setup'
            );
        }

        if (! $this->checkIfUserIsAdmin($user)) {
            return $this->respondToUnauthorizedRequest($request);
        }

        $isParent = backpack_user()?->person?->sacRole?->code === Person::ROLE_PARENT;
        if ($isParent) {
            abort_unless($request->routeIs('backpack', 'backpack.dashboard', 'backpack.logout.home', 'parent.*'), 403);
        }

        $response = $next($request);
        if ($isParent) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
