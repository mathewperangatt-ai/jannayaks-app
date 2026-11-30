<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RobThree\Auth\TwoFactorAuth;

/**
 * TOTP two-factor authentication for Jannayaks staff (Wave 3).
 *
 * Mandatory for the Jannayaks Security Administrator (security_admin):
 * enrollment is enforced before panel access, and every login requires a
 * fresh TOTP or recovery code until the browser session ends. Recovery codes
 * are single-use and hashed like passwords; TOTP secrets are encrypted at
 * rest via the User model casts.
 */
class SecurityTotpService
{
    private const ISSUER = 'Jannayaks';

    private const SESSION_KEY = 'security.totp_verified_at';

    private const SESSION_PENDING = 'security.totp_pending_enrollment';

    public function enroll(User $user): array
    {
        $secret = (new TwoFactorAuth(self::ISSUER, 6, 30))->createSecret();

        $codes = collect(range(1, 8))
            ->map(fn (): string => strtoupper(Str::random(10)))
            ->all();

        $user->forceFill([
            'totp_secret' => $secret,
            'totp_recovery_codes' => array_map(fn (string $code): string => bcrypt($code), $codes),
            'totp_enabled_at' => null, // Enabled only after a code is confirmed.
        ])->save();

        return [
            'secret' => $secret,
            // otpauth URI (v1.8 exposes getQRText(label, secret) rather than
            // getProvisioningUri); authenticator apps accept the setup key
            // directly, which is what the enrollment page presents.
            'uri' => (new TwoFactorAuth(self::ISSUER, 6, 30))->getQRText(self::ISSUER.' Security Admin: '.$user->email, $secret),
            'recovery_codes' => $codes, // Shown exactly once.
        ];
    }

    /**
     * Explicitly begin an enrollment or replacement: a fresh secret and
     * recovery codes are held as a PENDING enrollment in the session and are
     * only promoted to the account by confirmEnrollment(). The active
     * authenticator and the stored recovery codes remain untouched here, and
     * no database write happens until confirmation succeeds.
     */
    public function beginEnrollment(User $user): array
    {
        $secret = (new TwoFactorAuth(self::ISSUER, 6, 30))->createSecret();

        $codes = collect(range(1, 8))
            ->map(fn (): string => strtoupper(Str::random(10)))
            ->all();

        session([self::SESSION_PENDING => [
            'secret' => $secret,
            'codes' => array_map(fn (string $code): string => bcrypt($code), $codes),
            'created_at' => now()->timestamp,
        ]]);

        return [
            'secret' => $secret,
            // otpauth URI (v1.8 exposes getQRText(label, secret) rather than
            // getProvisioningUri); authenticator apps accept the setup key
            // directly, which is what the enrollment page presents.
            'uri' => (new TwoFactorAuth(self::ISSUER, 6, 30))->getQRText(self::ISSUER.' Security Admin: '.$user->email, $secret),
            'recovery_codes' => $codes, // Shown exactly once.
        ];
    }

    /**
     * Read-only peek at a pending enrollment for status pages. The pending
     * secret may be re-displayed (it remains decryptable in the session),
     * but recovery codes are held hashed and can never be rendered again.
     */
    public function pendingEnrollment(): ?array
    {
        $pending = session(self::SESSION_PENDING);

        if (! is_array($pending) || blank($pending['secret'] ?? null)) {
            return null;
        }

        return [
            'secret' => (string) $pending['secret'],
            'created_at' => $pending['created_at'] ?? null,
        ];
    }

    /**
     * Confirm a pending enrollment (from beginEnrollment) or, when NO
     * pending enrollment exists — e.g. right after the emergency
     * reset-totp command — the secret already stored on the account.
     *
     * When a pending enrollment exists, the submitted code is verified
     * ONLY against the pending secret: an invalid code returns false with
     * the pending enrollment retained, and the previously stored secret is
     * never consulted. Stored credentials are only replaced when the
     * pending secret confirms, so an abandoned replacement never disables
     * the working authenticator.
     */
    public function confirmEnrollment(User $user, string $code): bool
    {
        $pending = session(self::SESSION_PENDING);

        if (is_array($pending)) {
            if (! $this->verifyCode((string) ($pending['secret'] ?? ''), $code)) {
                // The pending enrollment is retained: the administrator may
                // retry the new authenticator code or begin again.
                return false;
            }

            $user->forceFill([
                'totp_secret' => (string) ($pending['secret'] ?? ''),
                'totp_recovery_codes' => array_values((array) ($pending['codes'] ?? [])),
                'totp_enabled_at' => now(),
            ])->save();
            session()->forget(self::SESSION_PENDING);
            $this->markSessionVerified();

            return true;
        }

        // No pending enrollment (e.g. after the emergency reset-totp
        // command): confirm against the stored secret.
        $secret = (string) $user->totp_secret;
        if ($secret === '') {
            return false;
        }

        if (! $this->verifyCode($secret, $code)) {
            return false;
        }

        $user->forceFill(['totp_enabled_at' => now()])->save();
        $this->markSessionVerified();

        return true;
    }

    /**
     * Login challenge: TOTP code or a single-use recovery code.
     */
    public function verifyChallenge(User $user, string $code): bool
    {
        if ($user->totp_enabled_at === null) {
            return false;
        }

        $trimmed = trim($code);

        // TOTP code first (window ±1 step for clock drift).
        $secret = (string) $user->totp_secret;
        if ($secret !== '' && $this->verifyCode($secret, $trimmed)) {
            $this->markSessionVerified();

            return true;
        }

        // Recovery codes: single use, hashed, order-independent. Consumption
        // is serialized: the user row is locked FOR UPDATE and the list is
        // re-read inside the transaction, so two concurrent submissions of
        // the same code cannot both verify against the pre-consumption list —
        // whichever attempt is serialized second re-reads the list and finds
        // the code already spent.
        $accepted = DB::transaction(function () use ($user, $trimmed) {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->totp_enabled_at === null) {
                return false;
            }

            $codes = $locked->totp_recovery_codes ?? [];

            foreach ($codes as $index => $hashed) {
                if (is_string($hashed) && str_starts_with($hashed, '$2') && password_verify($trimmed, $hashed)) {
                    unset($codes[$index]);
                    $locked->forceFill(['totp_recovery_codes' => array_values($codes)])->save();

                    return true;
                }
            }

            return false;
        });

        if ($accepted) {
            $this->markSessionVerified();
        }

        return $accepted;
    }

    public function isSessionVerified(): bool
    {
        $verifiedAt = session(self::SESSION_KEY);

        return is_numeric($verifiedAt) && (int) $verifiedAt > 0;
    }

    public function markSessionVerified(): void
    {
        // Session-scoped: expires when the browser session ends, and the
        // login flow clears it at every new login.
        session([self::SESSION_KEY => now()->timestamp]);
    }

    public function clearSessionVerification(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function needsEnrollment(User $user): bool
    {
        return $user->isSecurityAdmin()
            && ($user->totp_enabled_at === null || (string) $user->totp_secret === '');
    }

    private function verifyCode(string $secret, string $code): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $tfa = new TwoFactorAuth(self::ISSUER, 6, 30);

        try {
            return (bool) $tfa->verifyCode($secret, $code, 1);
        } catch (\Throwable) {
            return false;
        }
    }
}
