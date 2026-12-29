<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Deal extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['follow_up_at' => 'immutable_datetime', 'converted_at' => 'immutable_datetime', 'version' => 'integer', 'accepted_total_cents' => 'integer', 'closed_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    /** Resolve on read so a due callback reappears even without a scheduled worker. */
    protected function followUpStatus(): Attribute
    {
        return Attribute::get(fn (?string $status) => $status === 'postponed'
            && $this->follow_up_at?->lte(app(BusinessClock::class)->now()) ? 'active' : ($status ?? 'active'));
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function converter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    public function currentQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'current_quote_id');
    }

    public function draft(): HasOne
    {
        return $this->hasOne(Quote::class, 'deal_id')->where('status', 'draft');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'deal_id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function signature(): HasOne
    {
        return $this->hasOne(Signature::class);
    }

    public function acceptedQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
