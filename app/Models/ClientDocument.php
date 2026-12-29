<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use App\Support\SampleCatalog;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Hidden(['storage_key'])]
class ClientDocument extends Model
{
    use DemoRecord;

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

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function signature(): BelongsTo
    {
        return $this->belongsTo(Signature::class);
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $actor, Contact $contact): void
    {
        $categories = array_keys(SampleCatalog::categories($actor));
        $query->where('contact_id', $contact->id)
            ->whereIn('original_category', $categories)
            ->whereIn('category', $categories)
            ->where(fn (Builder $scope) => $scope->whereNull('deal_id')
                ->orWhereHas('deal', fn (Builder $deal) => $deal->where('contact_id', $contact->id)
                    ->whereHas('lead', fn (Builder $lead) => $lead->where('contact_id', $contact->id))))
            ->where(fn (Builder $scope) => $scope->whereNull('quote_id')
                ->orWhereHas('quote', fn (Builder $quote) => $quote->whereColumn('quotes.deal_id', 'client_documents.deal_id')))
            ->where(fn (Builder $scope) => $scope->whereNull('signature_id')
                ->orWhereHas('signature', fn (Builder $signature) => $signature->whereColumn('signatures.deal_id', 'client_documents.deal_id')
                    ->whereHas('deal', fn (Builder $deal) => $deal->whereColumn('accepted_quote_id', 'client_documents.quote_id'))));
    }
}
