<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemoCall extends Model
{
    use DemoRecord, HasFactory, HasUuids;

    public const LIFETIME_MINUTES = 30;

    public const ACTIVE = ['started', 'ended'];

    public const OUTCOMES = ['Connected', 'No answer', 'Busy', 'Wrong number'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cold' => 'boolean', 'started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime', 'duration_seconds' => 'integer', 'task_revision' => 'integer',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function interaction(): BelongsTo
    {
        return $this->belongsTo(Interaction::class);
    }

    public function elapsed(): int
    {
        return $this->duration_seconds ?? max(0, now()->getTimestamp() - $this->created_at->getTimestamp());
    }
}
