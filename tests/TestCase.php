<?php

namespace Tests;

use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function actingAs($user, $guard = null): static
    {
        parent::actingAs($user, $guard);

        $twoFactor = app(TwoFactorAuthentication::class);
        if ($user instanceof User && $twoFactor->isRequired($user)) {
            if (! $twoFactor->isEnabled($user)) {
                $user->forceFill([
                    'two_factor_secret' => $twoFactor->generateSecret(),
                    'two_factor_enabled_at' => now(),
                ])->save();
            }

            $this->withSession([
                TwoFactorAuthentication::VERIFIED_USER_ID => (string) $user->getAuthIdentifier(),
                TwoFactorAuthentication::VERIFIED_FACTOR_KEY => $twoFactor->sessionFactorKey($user),
            ]);
        }

        return $this;
    }
}
