<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use App\Support\BusinessClock;
use App\Support\SampleCatalog;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SampleFile extends Model
{
    use DemoRecord, HasFactory;

    protected $guarded = [];

    protected $attributes = ['version' => 1];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Gate the underlying template independently of the current filing category. */
    #[Scope]
    protected function visibleTo(Builder $query, User $actor, Contact $contact): void
    {
        $query->where('contact_id', $contact->id)
            ->whereIn('category', array_keys(SampleCatalog::categories($actor)))
            ->where(function (Builder $scope) use ($contact): void {
                $scope->whereNull('deal_id')->orWhereHas('deal', fn (Builder $deal) => $deal->where('contact_id', $contact->id)
                    ->whereHas('lead', fn (Builder $lead) => $lead->where('contact_id', $contact->id)));
            })
            ->where(function (Builder $scope) use ($actor, $contact): void {
                $scope->where(fn (Builder $sample) => $sample->where('source', 'sample')->whereNull('invoice_id')->whereIn('template', array_keys(SampleCatalog::templates($actor))))
                    ->orWhere(fn (Builder $invoice) => $invoice->where('source', 'generated')->where('template', 'issued_invoice')->where('category', 'invoice')
                        ->whereHas('invoice', fn (Builder $invoice) => $invoice->where('contact_id', $contact->id)->whereColumn('invoices.deal_id', 'sample_files.deal_id')->where('issued_on', '<=', app(BusinessClock::class)->now()->toDateString())));
            });
    }

    public static function attachInvoice(Invoice $invoice): self
    {
        $existing = static::where('invoice_id', $invoice->id)->first();
        if ($existing) {
            return $existing;
        }

        $deal = $invoice->deal()->where('contact_id', $invoice->contact_id)->firstOrFail();

        return static::create([
            ...(! static::withoutGlobalScopes()->whereKey($invoice->id)->exists() ? ['id' => $invoice->id] : []),
            'invoice_id' => $invoice->id, 'contact_id' => $invoice->contact_id, 'deal_id' => $deal->id,
            'template' => 'issued_invoice', 'category' => 'invoice', 'source' => 'generated',
            'added_by' => $invoice->issued_by, 'created_at' => $invoice->created_at, 'updated_at' => $invoice->created_at,
        ]);
    }
}
