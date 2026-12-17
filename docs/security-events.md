# Security-Event Logging and Retention (security-closeout-1)

**Purpose.** Durable, restricted records of security-sensitive authentication
and access events — the IP-bearing security evidence that previously existed
only transiently (in the rate limiter's cache or the expiring session row).

## What is recorded

| Event type | Outcomes | Where recorded |
|---|---|---|
| `auth.login` | success / failure | `Login`/`Failed` framework events + the unknown-username branch in `LoginController` (the `||` short-circuit means `Auth::attempt` never fires `Failed` for an unknown account) |
| `auth.password_reset_request` | success / google_only_notice / mail_transport_failure / no_matching_account | `PasswordResetLinkController::store` |
| `auth.password_reset_complete` | success / failure / blocked_suspended | `PasswordReset` framework event + `NewPasswordController` failure branches |
| `auth.oauth` | success / failure / blocked | `GoogleController::callback` + `completeLogin` |
| `auth.google_link` | success / failure / blocked | `GoogleLinkController::link` |
| `auth.totp_enroll` | success / failure | `SecurityTotpController::confirm` |
| `auth.totp_challenge` | success / failure | `SecurityTotpController::verify` |
| `security.rate_limited` | blocked | 429 renderable in `bootstrap/app.php`, sensitive routes only (`login.attempt`, `register.store`, `password.email`) |
| `security.access_denied` | blocked | `SetSecurityHeaders` middleware — 403 responses on the `admin`/`staff` namespace (Filament answers panel denials with a plain 403 response, which never reaches an exception renderable) |

A Google sign-in intentionally produces two complementary records: an
`auth.oauth success` (provenance) and the `auth.login success` the framework
event records (session/IP facts). This is provenance + outcome, not a
duplicate of the same fact.

## Fields

`event_type, outcome, actor_id (nullable), ip_address (nullable, max 45 —
IPv6-safe), user_agent (truncated 512), correlation_id (session id),
metadata (JSON, whitelisted per call site), preserved (bool), created_at`.

**Never stored:** passwords, reset tokens, OAuth/TOTP secrets, recovery
codes, session payloads, request payloads. The attempted username (failed
login) and submitted email (reset request) are identifiers stored in the
restricted table for abuse investigation.

## Client-IP resolution

`Request::ip()` under `TrustedProxiesConfig` — Cloudflare's published IP
ranges are the only trusted proxies. A forged `X-Forwarded-For` from an
untrusted hop is ignored; a legitimate Cloudflare-forwarded client IP is
recorded; IPv4 and IPv6 pass through unchanged. Proven by
`SecurityEventsTest` (trusted-forward, forged-header, IPv6 and loopback
cases).

## Access and limitations

No UI, no public route, no API. Inspect via an authorised operator query:
`php artisan tinker` → `App\Models\SecurityEvent::...`. **Not
database-level immutable** — the application's DB credentials can
technically write any table; tamper-resistance rests on Railway's access
control and the HMAC-signed integrity snapshots for profile evidence.
Recording is best-effort: a storage failure never breaks the flow being
observed.

## Retention (Workstream B)

`jannayaks:prune-security-events` runs daily at 02:05 UTC (scheduler
service). Deletes rows with `created_at < now(UTC) − 100 days` — the
owner's ≥90-day requirement with margin — except rows flagged `preserved`
or listed in `--keep-ids` (incident/legal hold). `--dry-run` reports the
count without deleting. Output contains counts only, never IPs.
`staff_action_logs` are deliberately NOT pruned by this command: they are
the longer-lived privileged-action audit trail.

External provider logs (Cloudflare, Railway) are governed by those
providers' own retention — not by this command.
