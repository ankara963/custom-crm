<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use App\Models\Concerns\NormalizesContact;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name', 'email', 'phone', 'normalized_phone', 'normalized_email', 'walkthrough_key', 'owner_id', 'version', 'company'])]
class Contact extends Model
{
    use DemoRecord, HasFactory, NormalizesContact;

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['do_not_contact_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
