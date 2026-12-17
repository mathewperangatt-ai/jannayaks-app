<?php

namespace Tests\Feature;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Security-closeout-1 (Workstream A/D): durable security-event recording.
 *
 * IP-resolution tests exercise the trusted-proxy behaviour directly: Laravel
 * resolves Request::ip() from the trusted Cloudflare ranges configured in
 * TrustedProxiesConfig, so the recorded IP proves the whole
 * Cloudflare → Railway → Laravel path, not just the listener wiring.
 */
class SecurityEventsTest extends TestCase
{
    use RefreshDatabase;

    private const string TRUSTED_CF_IPV4 = '173.245.48.1';
    private const string UNTRUSTED_IPV4 = '203.0.113.9';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function member(string $username = 'secevents', string $password = 'Sup3rSecret!Pass'): User
    {
        return User::query()->create([
            'username' => $username,
            'email' => $username.'@test.invalid',
            'password' => Hash::make($password),
            'role' => User::ROLE_MEMBER,
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function loginAs(string $remoteAddr, array $headers = [], string $username = 'secevents', string $password = 'Sup3rSecret!Pass'): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr]);
        $this->post('/login', [
            'username' => $username,
            'password' => $password,
        ], $headers);
    }

    public function test_successful_login_records_ip_user_agent_and_actor(): void
    {
        $user = $this->member();

        // A legitimate Cloudflare-forwarded client: the trusted edge address is
        // REMOTE_ADDR and the real client is appended in X-Forwarded-For.
        $this->loginAs(self::TRUSTED_CF_IPV4, ['X-Forwarded-For' => '198.51.100.7']);

        $event = SecurityEvent::query()->where('event_type', 'auth.login')->where('outcome', 'success')->latest('id')->first();

        $this->assertNotNull($event, 'a successful login must be recorded');
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('198.51.100.7', $event->ip_address, 'the real client IP behind a trusted Cloudflare edge must be recorded');
        $this->assertNotSame('', $event->user_agent);
        $this->assertNotNull($event->created_at);
    }

    public function test_forged_forwarded_header_from_untrusted_client_cannot_replace_the_ip(): void
    {
        $this->member('secevents2');

        // An attacker connecting directly (untrusted remote address) injects
        // X-Forwarded-For: the header must be ignored entirely.
        $this->loginAs(self::UNTRUSTED_IPV4, ['X-Forwarded-For' => '8.8.8.8'], 'secevents2');

        $event = SecurityEvent::query()->where('event_type', 'auth.login')->latest('id')->first();

        $this->assertNotNull($event);
        $this->assertSame(self::UNTRUSTED_IPV4, $event->ip_address, 'an untrusted hop must not be able to forge the recorded client IP');
    }

    public function test_failed_login_records_failure_without_creating_a_session(): void
    {
        $user = $this->member('secevents3');

        $sessionsBefore = \DB::table('sessions')->count();

        $this->loginAs(self::TRUSTED_CF_IPV4, ['X-Forwarded-For' => '198.51.100.8'], 'secevents3', 'wrong-password');

        $event = SecurityEvent::query()->where('event_type', 'auth.login')->where('outcome', 'failure')->latest('id')->first();

        $this->assertNotNull($event, 'a failed login must be recorded');
        $this->assertSame($user->id, $event->actor_id, 'the matched account is recorded as the actor');
        $this->assertSame('secevents3', $event->metadata['attempted_username'] ?? null);
        $this->assertSame('198.51.100.8', $event->ip_address);

        // The password itself must never appear anywhere in the record.
        $this->assertStringNotContainsString('wrong-password', json_encode($event->toArray()));

        // No session row: a failed login must not authenticate.
        $this->assertSame($sessionsBefore, \DB::table('sessions')->count(), 'a failed login must not create a session');
    }

    public function test_failed_login_for_unknown_account_records_null_actor(): void
    {
        $this->loginAs(self::TRUSTED_CF_IPV4, [], 'ghost.user.404', 'whatever-password');

        $event = SecurityEvent::query()->where('event_type', 'auth.login')->where('outcome', 'failure')->latest('id')->first();

        $this->assertNotNull($event);
        $this->assertNull($event->actor_id, 'unauthenticated outcomes must allow a null actor');
        $this->assertSame('ghost.user.404', $event->metadata['attempted_username'] ?? null);
    }

    public function test_password_reset_request_is_recorded(): void
    {
        $user = $this->member('secevents4');

        $this->withServerVariables(['REMOTE_ADDR' => self::TRUSTED_CF_IPV4]);
        $this->post('/forgot-password', ['email' => 'SECEVENTS4@test.invalid']);

        $event = SecurityEvent::query()->where('event_type', 'auth.password_reset_request')->latest('id')->first();

        $this->assertNotNull($event, 'the reset request must be recorded');
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('success', $event->outcome);
    }

    public function test_successful_password_reset_is_recorded(): void
    {
        $user = $this->member('secevents5');

        $this->withServerVariables(['REMOTE_ADDR' => self::TRUSTED_CF_IPV4]);
        $this->post('/forgot-password', ['email' => 'secevents5@test.invalid']);

        // The database stores only a HASH of the reset token — the usable
        // plaintext token must come from the broker itself.
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);
        $this->assertNotNull($token);

        $this->followingRedirects()->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'N3wSecret!Pass2',
            'password_confirmation' => 'N3wSecret!Pass2',
        ]);

        $event = SecurityEvent::query()->where('event_type', 'auth.password_reset_complete')->where('outcome', 'success')->latest('id')->first();

        $this->assertNotNull($event, 'a completed reset must be recorded');
        $this->assertSame($user->id, $event->actor_id);
        $this->assertStringNotContainsString((string) $token, json_encode($event->toArray()), 'the reset token must never be stored in the security record');
    }

    public function test_invalid_reset_token_completion_is_recorded_as_failure(): void
    {
        $user = $this->member('secevents6');

        $this->withServerVariables(['REMOTE_ADDR' => self::TRUSTED_CF_IPV4]);
        $this->followingRedirects()->post('/reset-password', [
            'token' => 'invalid-token-value-000',
            'email' => $user->email,
            'password' => 'N3wSecret!Pass3',
            'password_confirmation' => 'N3wSecret!Pass3',
        ]);

        $event = SecurityEvent::query()->where('event_type', 'auth.password_reset_complete')->where('outcome', 'failure')->latest('id')->first();

        $this->assertNotNull($event, 'a failed reset completion must be recorded');
        $this->assertStringNotContainsString('invalid-token-value-000', json_encode($event->toArray()));
    }

    public function test_rate_limit_trip_on_sensitive_route_is_recorded(): void
    {
        $this->member('secevents7');

        $this->withServerVariables(['REMOTE_ADDR' => self::TRUSTED_CF_IPV4]);
        for ($i = 0; $i < 6; $i++) {
            $this->post('/forgot-password', ['email' => 'nobody'.$i.'@test.invalid']);
        }

        $event = SecurityEvent::query()->where('event_type', 'security.rate_limited')->latest('id')->first();

        $this->assertNotNull($event, 'a rate-limit trip on a sensitive route must be recorded');
        $this->assertSame('password.email', $event->metadata['route'] ?? null);
    }

    public function test_access_denied_on_admin_surface_is_recorded(): void
    {
        $user = $this->member('secevents8');

        // A signed-in member reaching the staff-only Filament panel: denied
        // with a plain 403 response by the panel's access check.
        $this->actingAs($user);
        $this->withServerVariables(['REMOTE_ADDR' => self::TRUSTED_CF_IPV4]);
        $this->get('/admin/applications');

        $event = SecurityEvent::query()->where('event_type', 'security.access_denied')->latest('id')->first();

        // The exact trigger depends on which guard denies first; the record
        // must exist for a denied admin-surface attempt by a non-staff member.
        $this->assertNotNull($event, 'a denied admin-surface attempt must be recorded');
        $this->assertStringStartsWith('admin', (string) ($event->metadata['path'] ?? ''), 'the recorded path must be on the admin surface');
    }

    public function test_ipv6_client_is_recorded_through_trusted_proxy(): void
    {
        $this->member('secevents9');

        // Cloudflare's trusted IPv6 edge forwarding an IPv6 client.
        $this->withServerVariables(['REMOTE_ADDR' => '2400:cb00::1']);
        $this->post('/login', [
            'username' => 'secevents9',
            'password' => 'Sup3rSecret!Pass',
        ], ['X-Forwarded-For' => '2001:db8::5']);

        $event = SecurityEvent::query()->where('event_type', 'auth.login')->where('outcome', 'success')->latest('id')->first();

        $this->assertNotNull($event);
        $this->assertSame('2001:db8::5', $event->ip_address, 'IPv6 client addresses must be recorded unchanged');
    }

    public function test_loopback_internal_action_is_not_misrepresented_as_external(): void
    {
        // An in-container action (REMOTE_ADDR 127.0.0.1, no proxy headers) —
        // the recorded IP must stay the loopback address, proving the logger
        // does not invent an external client.
        $this->member('secevents10');
        $this->loginAs('127.0.0.1', [], 'secevents10');

        $event = SecurityEvent::query()->where('event_type', 'auth.login')->where('outcome', 'success')->latest('id')->first();

        $this->assertNotNull($event);
        $this->assertSame('127.0.0.1', $event->ip_address);
    }

    public function test_staff_action_logging_remains_unchanged(): void
    {
        $before = \DB::table('staff_action_logs')->count();

        $this->member('secevents11');
        $this->loginAs(self::TRUSTED_CF_IPV4, [], 'secevents11');

        // A member login must NOT create a staff-action record — that table
        // is the privileged-action audit trail and is untouched by this task.
        $this->assertSame($before, \DB::table('staff_action_logs')->count());
    }
}
