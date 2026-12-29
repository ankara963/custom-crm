<?php

namespace App\Models;

use App\Models\Concerns\DemoRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class ClientFileEvent extends Model
{
    use DemoRecord;

    protected $guarded = [];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(ClientDocument|SampleFile $file, User $actor, string $action): void
    {
        $restricted = ['id', 'ss_card'];
        $private = in_array($file->category, $restricted, true) || in_array($file->getOriginal('category'), $restricted, true)
            || ($file instanceof ClientDocument
                ? in_array($file->original_category, $restricted, true)
                : in_array($file->template, ['id_example', 'card_example'], true));

        static::create([
            'contact_id' => $file->contact_id, 'deal_id' => $file->deal_id,
            'document_id' => $file instanceof ClientDocument ? $file->id : null,
            'sample_file_id' => $file instanceof SampleFile ? $file->id : null,
            'actor_id' => $actor->id, 'action' => $action, 'admin_only' => $private,
        ]);
    }

    /** The caller supplies only the files visible to this staff member in the selected record. */
    public static function recent(User $actor, Contact $contact, ?int $dealId, Collection $samples, Collection $documents): Collection
    {
        return static::where('contact_id', $contact->id)
            ->when($dealId, fn (Builder $query) => $query->where('deal_id', $dealId))
            ->unless($actor->can('admin'), fn (Builder $query) => $query->where('admin_only', false))
            ->where(fn (Builder $query) => $query->whereIn('document_id', $documents->pluck('id'))
                ->orWhereIn('sample_file_id', $samples->pluck('id'))
                ->orWhere('action', 'Sample removed'))
            ->with('actor:id,name')->latest('id')->limit(50)->get()
            ->map(fn (self $event) => [
                ...$event->only('action', 'document_id', 'sample_file_id', 'created_at'),
                'actor' => $event->actor->name,
            ]);
    }
}
