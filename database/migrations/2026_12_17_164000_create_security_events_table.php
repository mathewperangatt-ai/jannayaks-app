<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security-closeout-1 (Workstream A): durable, restricted record of
 * security-sensitive authentication and access events — login outcomes,
 * password-reset requests/completions, Google OAuth/account-linking
 * outcomes, TOTP outcomes, security-relevant access denials and rate-limit
 * trips on sensitive routes.
 *
 * Purpose: the owner's requirement that IP-bearing security evidence is
 * retained for at least 90 days (implemented as 100 days, see the pruning
 * command). Before this table, failed sign-in attempts, reset requests and
 * TOTP failures existed only transiently in the rate limiter or vanished
 * with the session row.
 *
 * Deliberately excluded: passwords, reset tokens, OAuth/TOTP secrets,
 * recovery codes, session payloads and any full request payload. The
 * attempted username/email identifier is stored where it is necessary to
 * investigate abuse (it is an identifier, not a credential).
 *
 * Access: no UI, no public route, no API. Rows are inspected through an
 * authorised operator query only. Not claimed to be database-level
 * immutable — see the close-out limitations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type', 64)->index();
            $table->string('outcome', 32);
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('user_agent', 512)->nullable();
            $table->string('correlation_id', 64)->nullable()->index();
            $table->json('metadata')->nullable();
            $table->boolean('preserved')->default(false)->index();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
