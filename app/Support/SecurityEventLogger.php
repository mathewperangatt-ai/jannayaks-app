<?php

namespace App\Support;

use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Workstream A (security-closeout-1): the single write path for the
 * security_events table.
 *
 * - Resolves the client IP through the framework's request object, which
 *   honours ONLY the trusted Cloudflare proxy ranges configured in
 *   TrustedProxiesConfig. A forged client-supplied X-Forwarded-For from an
 *   untrusted hop therefore cannot replace the real address, and both IPv4
 *   and IPv6 flow through unchanged.
 * - Never raises: a logging failure must never break the authentication or
 *   access flow it is observing. Failures are reported to the application
 *   log without any IP address or metadata content.
 * - Never accepts credential values: callers pass explicit, whitelisted
 *   metadata only. No request payloads are copied.
 */
class SecurityEventLogger
{
    public static function record(string $eventType, string $outcome, ?int $actorId = null, array $metadata = []): ?SecurityEvent
    {
        try {
            /** @var Request|null $request */
            $request = app()->bound('request') ? request() : null;

            $ip = $request?->ip();
            $userAgent = $request ? substr((string) $request->userAgent(), 0, 512) : null;
            $correlation = null;
            try {
                $correlation = $request?->hasSession() && $request->session()->getId() !== ''
                    ? substr((string) $request->session()->getId(), 0, 64)
                    : null;
            } catch (\Throwable) {
                $correlation = null;
            }

            return SecurityEvent::query()->create([
                'event_type' => $eventType,
                'outcome' => $outcome,
                'actor_id' => $actorId,
                'ip_address' => $ip !== null ? substr($ip, 0, 45) : null,
                'user_agent' => $userAgent,
                'correlation_id' => $correlation,
                'metadata' => $metadata === [] ? null : $metadata,
            ]);
        } catch (\Throwable $e) {
            // Security-event recording is best-effort by design: an
            // unavailable database must not turn into an authentication
            // outage. Report without any event content.
            Log::warning('security_event_record_failed', ['error' => substr($e->getMessage(), 0, 120)]);

            return null;
        }
    }
}
