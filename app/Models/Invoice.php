<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issued_on' => 'immutable_date:Y-m-d', 'quote_version' => 'integer', 'total_cents' => 'integer'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function dues(): HasMany
    {
        return $this->hasMany(InvoiceDue::class)->orderBy('due_date')->orderBy('position')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->orderBy('received_on')->orderBy('id');
    }
}
