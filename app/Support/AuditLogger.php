<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuditLogger
{
    /**
     * Record sensitive NOC administrative actions to the dedicated daily audit log.
     *
     * @param  array<string, mixed>  $context
     */
    public static function record(string $action, array $context = [], ?Request $request = null): void
    {
        $req = $request ?? request();
        $actor = $req?->user();

        Log::channel('audit')->info($action, array_merge([
            'actor_id' => $actor?->id,
            'actor_username' => $actor?->username,
            'actor_role' => $actor?->role,
            'ip' => $req?->ip(),
        ], $context));
    }
}
