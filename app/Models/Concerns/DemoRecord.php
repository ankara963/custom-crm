<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait DemoRecord
{
    protected static function bootDemoRecord(): void
    {
        static::addGlobalScope('demo', static function (Builder $builder): void {
            $builder->where($builder->qualifyColumn('is_demo'), true);
        });

        static::creating(static function (self $record): void {
            $record->is_demo = true;
        });
    }
}
