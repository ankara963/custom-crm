<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteRow extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected $attributes = [];

    protected function casts(): array
    {
        return ['due_date' => 'date:Y-m-d', 'amount_cents' => 'integer', 'position' => 'integer'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
