<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_uuid',
    'occurred_at',
    'user_id',
    'user_name',
    'user_email',
    'user_role',
    'ip_address',
    'category',
    'action',
    'target_resource',
    'sql_query',
    'chronicle_payload',
    'previous_hash',
    'event_hash',
])]
class AuditTrailEvent extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'chronicle_payload' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
