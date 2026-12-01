<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Fixture;
use App\Models\User;

class Audit
{
    public function log(?User $actor, string $action, string $description, ?Fixture $fixture = null): void
    {
        AuditLog::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'description' => mb_substr($description, 0, 500),
            'fixture_id' => $fixture?->id,
            'created_at' => now(),
        ]);
    }
}
