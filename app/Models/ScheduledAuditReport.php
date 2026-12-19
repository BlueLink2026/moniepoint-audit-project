<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name',
    'target_view',
    'frequency',
    'schedule_time',
    'day_of_week',
    'recipients',
    'currency',
    'mask_pii',
    'is_active',
    'last_run_at',
    'last_run_status',
    'last_row_count',
    'created_by',
])]
class ScheduledAuditReport extends Model
{
    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'mask_pii' => 'boolean',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'last_row_count' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scheduleSummary(): string
    {
        if ($this->frequency === 'weekly') {
            $day = $this->day_of_week ?: 'Monday';

            return "Weekly on {$day} at {$this->schedule_time} UTC";
        }

        return "Daily at {$this->schedule_time} UTC";
    }
}
