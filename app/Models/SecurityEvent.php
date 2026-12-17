<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single security-sensitive event (Workstream A, security-closeout-1).
 *
 * Written exclusively through SecurityEventLogger::record(). Never stores
 * credentials of any kind. Not exposed through any UI or public route; the
 * authorised operator inspects it with a controlled read-only query.
 */
class SecurityEvent extends Model
{
    protected $fillable = [
        'event_type',
        'outcome',
        'actor_id',
        'ip_address',
        'user_agent',
        'correlation_id',
        'metadata',
        'preserved',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'preserved' => 'boolean',
        ];
    }
}
