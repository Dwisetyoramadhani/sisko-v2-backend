<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];

    public static function record(?int $actor, string $action, string $type, ?string $id = null, ?array $old = null, ?array $new = null, ?string $reason = null): void
    {
        self::query()->create(['actor_id' => $actor, 'action' => $action, 'resource_type' => $type, 'resource_id' => $id, 'old_values' => $old, 'new_values' => $new, 'reason' => $reason, 'ip_address' => Request::ip()]);
    }
}
