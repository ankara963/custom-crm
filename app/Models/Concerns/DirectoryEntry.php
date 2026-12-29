<?php

namespace App\Models\Concerns;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

trait DirectoryEntry
{
    protected static function bootDirectoryEntry(): void
    {
        static::saving(static function (self $entry): void {
            $entry->name = Str::squish($entry->name);
            $entry->normalized_name = Str::lower($entry->name);
        });
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
