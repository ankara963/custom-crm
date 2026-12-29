<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Task extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected $attributes = ['state' => 'open', 'revision' => 1];

    protected function casts(): array
    {
        return ['sales_follow_up' => 'boolean', 'due_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'canceled_at' => 'immutable_datetime', 'revision' => 'integer'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function previousTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'previous_task_id');
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(Task::class, 'previous_task_id');
    }

    public function interaction(): HasOne
    {
        return $this->hasOne(Interaction::class, 'task_id');
    }
}
