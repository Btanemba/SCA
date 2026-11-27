<?php

namespace App\Services;

use App\Models\Person;
use App\Models\TwoFactorTrustedDevice;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthentication
{
    public const TRUSTED_DEVICE_COOKIE = 'springcare_trusted_2fa_device';

    public const TRUSTED_DEVICE_DAYS = 4;

    public const PENDING_USER_ID = 'two_factor.pending_user_id';

    public const PENDING_AT = 'two_factor.pending_at';

    public const REMEMBER = 'two_factor.remember';

    public const VERIFIED_USER_ID = 'two_factor.verified_user_id';

    public const VERIFIED_FACTOR_KEY = 'two_factor.verified_factor_key';

    public const RECOVERY_CODES = 'two_factor.recovery_codes';

    private Google2FA $totp;

    public function __construct()
    {
        $this->totp = new Google2FA();
    }

    public function isRequired(User $user): bool
    {
        return in_array($user->person?->sacRole?->code, [
            Person::ROLE_STAFF,
            Person::ROLE_ACCOUNTANT,
            Person::ROLE_FOUNDER,
            Person::ROLE_ADMIN,
        ], true);
    }

    public function isEnabled(User $user): bool
    {
        return $user->two_factor_enabled_at !== null && $user->two_factor_secret !== null;
    }

    public function isVerifiedForSession(User $user, Request $request): bool
    {
        $verifiedUserId = (string) $request->session()->get(self::VERIFIED_USER_ID, '');
        $verifiedFactorKey = (string) $request->session()->get(self::VERIFIED_FACTOR_KEY, '');
        $currentFactorKey = $this->sessionFactorKey($user);

        return $verifiedUserId !== ''
            && $currentFactorKey !== null
            && $verifiedFactorKey !== ''
            && hash_equals((string) $user->getAuthIdentifier(), $verifiedUserId)
            && hash_equals($currentFactorKey, $verifiedFactorKey);
    }

    public function sessionFactorKey(User $user): ?string
    {
        if (! $this->isEnabled($user)) {
            return null;
        }

        return hash('sha256', $user->two_factor_secret);
    }

    public function generateSecret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    public function verifyTotp(string $secret, string $code): bool
    {
        return (bool) $this->totp->verifyKey($secret, $code, 1);
    }

    public function provisioningUri(User $user): string
    {
        $issuer = config('app.name');
        $label = rawurlencode($issuer).':'.rawurlencode($user->email);

        return 'otpauth://totp/'.$label.'?secret='.$user->two_factor_secret
            .'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    public function qrCodeDataUri(User $user): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($this->provisioningUri($user)));
    }

    public function generateRecoveryCodes(): array
    {
        return array_map(fn () => Str::upper(Str::random(10)), range(1, 8));
    }

    public function hashRecoveryCodes(array $codes): array
    {
        return array_map(fn (string $code) => Hash::make($code), $codes);
    }

    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $code = Str::upper(str_replace([' ', '-'], '', trim($code)));
        $storedCodes = $user->two_factor_recovery_codes ?? [];

        foreach ($storedCodes as $index => $hash) {
            if (! Hash::check($code, $hash)) {
                continue;
            }

            unset($storedCodes[$index]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($storedCodes)])->save();

            return true;
        }

        return false;
    }

    public function hasTrustedDevice(User $user, Request $request): bool
    {
        $token = $request->cookie(self::TRUSTED_DEVICE_COOKIE);
        if (! is_string($token) || strlen($token) !== 64 || ! ctype_alnum($token)) {
            return false;
        }

        $device = TwoFactorTrustedDevice::query()
            ->where('user_id', $user->getKey())
            ->where('token_hash', hash('sha256', $token))
            ->first();
        if (! $device) {
            return false;
        }
        if ($device->expires_at->isPast()) {
            $device->delete();

            return false;
        }

        $device->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    public function trustDevice(User $user, Request $request): string
    {
        $existingToken = $request->cookie(self::TRUSTED_DEVICE_COOKIE);
        if (is_string($existingToken) && strlen($existingToken) === 64 && ctype_alnum($existingToken)) {
            $user->twoFactorTrustedDevices()
                ->where('token_hash', hash('sha256', $existingToken))
                ->delete();
        }

        $user->twoFactorTrustedDevices()->where('expires_at', '<=', now())->delete();

        $token = Str::random(64);
        $user->twoFactorTrustedDevices()->create([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::TRUSTED_DEVICE_DAYS),
            'last_used_at' => now(),
        ]);

        return $token;
    }

    public function revokeTrustedDevices(User $user): void
    {
        $user->twoFactorTrustedDevices()->delete();
    }
}
