<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use App\Models\Concerns\NormalizesContact;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['key', 'name', 'email', 'phone', 'normalized_phone', 'normalized_email', 'walkthrough_key', 'contact_id', 'service_id', 'source', 'broker_id', 'creator_id', 'owner_id', 'stage', 'converted_at', 'entered_at', 'next_action', 'next_action_date', 'parked_at', 'park_reason', 'version', 'note', 'request_key', 'request_hash', 'private_intake'])]
class Lead extends Model
{
    use DemoRecord, HasFactory, NormalizesContact;

    protected $hidden = ['request_key', 'request_hash', 'private_intake'];

    protected $attributes = ['stage' => 'New lead', 'version' => 1];

    protected function casts(): array
    {
        return [
            'converted_at' => 'datetime',
            'entered_at' => 'datetime',
            'parked_at' => 'datetime',
            'next_action_date' => 'date:Y-m-d',
            'version' => 'integer',
            'private_intake' => 'encrypted:array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function broker(): BelongsTo
    {
        return $this->belongsTo(Broker::class, 'broker_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function nextTask(): HasOne
    {
        return $this->hasOne(Task::class)->where('state', 'open')->orderBy('due_at')->orderBy('id');
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    public function deal(): HasOne
    {
        return $this->hasOne(Deal::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LeadEvent::class);
    }
}
