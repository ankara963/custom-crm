<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receipt extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected $hidden = ['request_key'];

    protected function casts(): array
    {
        return ['received_on' => 'immutable_date:Y-m-d', 'amount_cents' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class)->orderBy('id');
    }
}
