<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvoiceDue extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date:Y-m-d', 'amount_cents' => 'integer', 'position' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class, 'due_id');
    }
}
