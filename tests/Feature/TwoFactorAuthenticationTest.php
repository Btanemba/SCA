<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\SacRole;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_privileged_login_requires_enrollment_before_authentication(): void
    {
        $user = $this->userForRole(Person::ROLE_STAFF);

        $this->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('backpack.two-factor.setup'));
        $this->assertGuest(config('backpack.base.guard'));

        $this->get(route('backpack.two-factor.setup'))->assertOk()->assertSee('Authenticator setup QR code');
        $secret = $user->fresh()->two_factor_secret;
        $code = (new Google2FA())->getCurrentOtp($secret);

        $this->post(route('backpack.two-factor.enroll'), ['code' => $code])
            ->assertRedirect(route('backpack.two-factor.recovery'));
        $this->assertAuthenticatedAs($user, config('backpack.base.guard'));
        $this->assertNotNull($user->fresh()->two_factor_enabled_at);
        $recoveryCodes = session(TwoFactorAuthentication::RECOVERY_CODES);
        $this->assertCount(8, $recoveryCodes);
        $this->assertTrue(Hash::check($recoveryCodes[0], $user->fresh()->two_factor_recovery_codes[0]));
        $this->get(route('backpack.two-factor.recovery'))->assertOk()->assertSee('Save your recovery codes');
    }

    public function test_privileged_login_requires_a_code_after_enrollment(): void
    {
        $user = $this->userForRole(Person::ROLE_ACCOUNTANT);
        $secret = app(TwoFactorAuthentication::class)->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('RECOVERY123')],
        ])->save();

        $this->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('backpack.two-factor.challenge'));
        $this->assertGuest(config('backpack.base.guard'));

        $code = (new Google2FA())->getCurrentOtp($secret);
        $this->get(route('backpack.two-factor.challenge'))
            ->assertOk()
            ->assertSee('Trust this device for 4 days');
        $this->post(route('backpack.two-factor.verify'), ['code' => $code])
            ->assertRedirect(backpack_url('dashboard'));
        $this->assertAuthenticatedAs($user, config('backpack.base.guard'));
        $this->assertCount(0, $user->twoFactorTrustedDevices);
    }

    public function test_trusted_device_skips_future_challenges_until_four_day_expiry(): void
    {
        $user = $this->userForRole(Person::ROLE_STAFF);
        $secret = app(TwoFactorAuthentication::class)->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
        ])->save();

        $this->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('backpack.two-factor.challenge'));
        $code = (new Google2FA())->getCurrentOtp($secret);
        $response = $this->post(route('backpack.two-factor.verify'), [
            'code' => $code,
            'trust_device' => '1',
        ])->assertRedirect(backpack_url('dashboard'));

        $cookie = $response->getCookie(TwoFactorAuthentication::TRUSTED_DEVICE_COOKIE);
        $this->assertNotNull($cookie);
        $device = $user->twoFactorTrustedDevices()->firstOrFail();
        $this->assertTrue($device->expires_at->between(now()->addDays(4)->subMinute(), now()->addDays(4)->addMinute()));

        $this->post(backpack_url('logout'))->assertRedirect();
        $this->withCookie(TwoFactorAuthentication::TRUSTED_DEVICE_COOKIE, $cookie->getValue())
            ->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(backpack_url('dashboard'));
        $this->assertAuthenticatedAs($user, config('backpack.base.guard'));

        $this->post(backpack_url('logout'))->assertRedirect();
        $this->travel(5)->days();
        $this->withCookie(TwoFactorAuthentication::TRUSTED_DEVICE_COOKIE, $cookie->getValue())
            ->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('backpack.two-factor.challenge'));
    }

    public function test_recovery_codes_can_only_be_used_once(): void
    {
        $user = $this->userForRole(Person::ROLE_FOUNDER);
        $secret = app(TwoFactorAuthentication::class)->generateSecret();
        $recoveryCode = 'RECOVERY123';
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [Hash::make($recoveryCode)],
        ])->save();

        $this->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('backpack.two-factor.challenge'));
        $this->post(route('backpack.two-factor.verify'), ['code' => $recoveryCode])
            ->assertRedirect(route('backpack.two-factor.setup'));
        $this->assertGuest(config('backpack.base.guard'));
        $this->assertNull($user->fresh()->two_factor_enabled_at);

        $this->get(route('backpack.two-factor.setup'))->assertOk()->assertSee('Recovery code accepted.');
        $newSecret = $user->fresh()->two_factor_secret;
        $newCode = (new Google2FA())->getCurrentOtp($newSecret);
        $this->post(route('backpack.two-factor.enroll'), ['code' => $newCode])
            ->assertRedirect(route('backpack.two-factor.recovery'));
        $this->assertAuthenticatedAs($user, config('backpack.base.guard'));

        $this->post(backpack_url('logout'))->assertRedirect();
        $this->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('backpack.two-factor.challenge'));
        $this->post(route('backpack.two-factor.verify'), ['code' => $recoveryCode])
            ->assertSessionHasErrors('code');
        $this->assertGuest(config('backpack.base.guard'));
    }

    public function test_parent_login_does_not_require_authenticator_setup(): void
    {
        $user = $this->userForRole(Person::ROLE_PARENT);

        $this->post(backpack_url('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(backpack_url('dashboard'));
        $this->assertAuthenticatedAs($user, config('backpack.base.guard'));
    }

    public function test_unverified_authenticated_session_is_sent_to_the_two_factor_challenge(): void
    {
        $user = $this->userForRole(Person::ROLE_ADMIN);
        $user->forceFill([
            'two_factor_secret' => app(TwoFactorAuthentication::class)->generateSecret(),
            'two_factor_enabled_at' => now(),
        ])->save();
        backpack_auth()->login($user);

        $this->get(backpack_url('dashboard'))
            ->assertRedirect(route('backpack.two-factor.challenge'));
        $this->assertGuest(config('backpack.base.guard'));
    }

    public function test_account_manager_can_reset_two_factor_and_old_sessions_must_reenroll(): void
    {
        $admin = $this->userForRole(Person::ROLE_ADMIN);
        $staff = $this->userForRole(Person::ROLE_STAFF);
        $secret = app(TwoFactorAuthentication::class)->generateSecret();
        $staff->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('RECOVERY123')],
        ])->save();
        $staff->twoFactorTrustedDevices()->create([
            'token_hash' => hash('sha256', 'trusted-device-token'),
            'expires_at' => now()->addDays(3),
        ]);

        $this->actingAs($admin, config('backpack.base.guard'))
            ->get(backpack_url('person/'.$staff->person->id.'/edit'))
            ->assertOk()
            ->assertSee('Reset 2FA');

        $this->postJson(route('person.two-factor.reset', $staff->person->id))
            ->assertOk()
            ->assertJsonPath('message', 'Two-factor authentication has been reset. They must set up a new authenticator at their next sign-in.');
        $this->assertNull($staff->fresh()->two_factor_secret);
        $this->assertNull($staff->fresh()->two_factor_enabled_at);
        $this->assertNull($staff->fresh()->two_factor_recovery_codes);
        $this->assertDatabaseMissing('two_factor_trusted_devices', ['user_id' => $staff->id]);

        $staff = $staff->fresh();
        backpack_auth()->logout();
        backpack_auth()->login($staff);
        $this->withSession([
            TwoFactorAuthentication::VERIFIED_USER_ID => (string) $staff->getAuthIdentifier(),
            TwoFactorAuthentication::VERIFIED_FACTOR_KEY => hash('sha256', $secret),
        ]);
        $this->get(backpack_url('dashboard'))
            ->assertRedirect(route('backpack.two-factor.setup'));
    }

    public function test_staff_cannot_reset_another_users_two_factor(): void
    {
        $staff = $this->userForRole(Person::ROLE_STAFF);
        $target = $this->userForRole(Person::ROLE_ACCOUNTANT);

        $this->actingAs($staff, config('backpack.base.guard'))
            ->postJson(route('person.two-factor.reset', $target->person->id))
            ->assertForbidden();
    }

    private function userForRole(string $code): User
    {
        $role = SacRole::firstOrCreate(['code' => $code], ['name' => $code, 'order' => 1]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        Person::create([
            'user_id' => $user->id,
            'sac_role_id' => $role->id,
            'first_name' => $code,
            'last_name' => 'User',
        ]);

        return $user;
    }
}
