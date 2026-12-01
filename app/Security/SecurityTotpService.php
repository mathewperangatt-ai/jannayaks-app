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
            'totp_last_timestep' => null, // Fresh secret: replay tracking starts over.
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

            // Promote atomically: the user row is locked FOR UPDATE and both
            // the secret activation and the replay-tracking reset happen in
            // this one transaction, so a concurrent verifyChallenge either
            // serializes behind the completed promotion — finding the new
            // secret active with clean tracking — or waits for it. The reset
            // can never erase a consumption that happened mid-promotion,
            // because no consumption can run while the row is locked.
            $promoted = DB::transaction(function () use ($user, $pending) {
                $locked = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return false;
                }

                $locked->forceFill([
                    'totp_secret' => (string) ($pending['secret'] ?? ''),
                    'totp_recovery_codes' => array_values((array) ($pending['codes'] ?? [])),
                    'totp_enabled_at' => now(),
                    'totp_last_timestep' => null, // Fresh secret: replay tracking starts over.
                ])->save();

                // The model's dirty check can skip a null reset (its in-memory
                // original may already be null while the row holds a step
                // consumed by another request in this session); force the reset
                // at the query level so replay tracking always restarts.
                User::query()->whereKey($user->getKey())->update(['totp_last_timestep' => null]);

                return true;
            });

            if ($promoted) {
                $user->setRelations([])->refresh(); // Sync the caller's instance with the promoted row.
                session()->forget(self::SESSION_PENDING);
                $this->markSessionVerified();
            }

            return $promoted;
        }

        // No pending enrollment (e.g. after the emergency reset-totp
        // command): confirm against the stored secret, mirroring the
        // promotion's atomic enable-and-reset guarantees — but ONLY for an
        // account whose TOTP is not yet enabled. An already-enabled account
        // must not be able to reset its replay tracking through this
        // fallback (that would permit replaying a consumed code).
        $secret = (string) $user->totp_secret;
        if ($secret === '') {
            return false;
        }

        return (bool) DB::transaction(function () use ($user, $code) {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->totp_enabled_at !== null) {
                // Already enabled: confirmation runs through the pending
                // promotion; the fallback cannot reset replay tracking.
                return false;
            }

            if (! $this->verifyCode((string) $locked->totp_secret, $code)) {
                return false;
            }

            $locked->forceFill([
                'totp_enabled_at' => now(),
                'totp_last_timestep' => null, // Confirmed for the stored secret: replay tracking starts over.
            ])->save();

            $this->markSessionVerified();

            $user->setRelations([])->refresh(); // Sync the caller's instance with the enabled row.

            return true;
        });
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

        // TOTP code first (window ±1 step for clock drift). The matched
        // time-step is consumed atomically: a code that has already
        // authenticated this account is rejected as a replay and never
        // marks the session as verified.
        $secret = (string) $user->totp_secret;
        if ($secret !== '') {
            $timeslice = $this->matchTotpTimeStep($secret, $trimmed);

            if ($timeslice !== null && $this->consumeTotpTimeStep($user, $trimmed, $timeslice)) {
                $this->markSessionVerified();

                return true;
            }

            if ($timeslice !== null) {
                // The code is valid but its time-step was already consumed:
                // reject the replay outright instead of falling through to
                // the recovery-code path.
                return false;
            }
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

    /**
     * Identify the exact time-step of a submitted code using the TwoFactorAuth
     * library's own drift window (±1 step), without consuming anything. The
     * library reports the matched time-slice through its by-reference
     * $timeslice parameter (0 when nothing matched).
     *
     * @return int|null the matched time-slice, or null when the code is not valid
     */
    private function matchTotpTimeStep(string $secret, string $code): ?int
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $tfa = new TwoFactorAuth(self::ISSUER, 6, 30);
        $timeslice = 0;

        try {
            $matched = $tfa->verifyCode($secret, $code, 1, null, $timeslice);
        } catch (\Throwable) {
            return null;
        }

        if (! $matched || $timeslice <= 0) {
            return null;
        }

        return (int) $timeslice;
    }

    /**
     * Atomically consume a matched TOTP time-step: the user row is locked
     * FOR UPDATE, the code is re-verified against the row's CURRENT secret
     * (a replacement that happened mid-flight invalidates the attempt), and
     * the step is accepted only if it is strictly newer than the last
     * accepted one. Two simultaneous requests can never both consume the
     * same time-step.
     */
    private function consumeTotpTimeStep(User $user, string $code, int $timeslice): bool
    {
        return (bool) DB::transaction(function () use ($user, $code, $timeslice) {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->totp_enabled_at === null || (string) $locked->totp_secret === '') {
                return false;
            }

            if (! $this->verifyCode((string) $locked->totp_secret, $code)) {
                return false;
            }

            $last = $locked->totp_last_timestep;
            if ($last !== null && (int) $last >= $timeslice) {
                return false; // Replay: this time-step was already consumed.
            }

            $locked->forceFill(['totp_last_timestep' => $timeslice])->save();

            return true;
        });
    }
}
