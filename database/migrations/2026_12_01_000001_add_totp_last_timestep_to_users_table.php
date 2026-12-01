<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 5 — TOTP replay protection.
 *
 * Records the last accepted TOTP time-step per account so the same
 * authenticator code cannot be accepted twice within (or across) its
 * validity window. Nullable: null means no time-step has been consumed for
 * the current authenticator secret (fresh enrollment, replacement or
 * emergency reset).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('totp_last_timestep')
                ->nullable()
                ->after('totp_enabled_at')
                ->comment('Last accepted TOTP time-step (replay protection; null = none consumed for this secret).');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('totp_last_timestep');
        });
    }
};
