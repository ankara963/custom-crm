<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Support\DemoDataset;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Signature('crm:setup-services {--dry-run : Preview changes without writing to the directory}')]
#[Description('Create or reactivate the four approved CRM services')]
class SetupServices extends Command
{
    private const SERVICES = [
        'Maxed-out credit card relief',
        'Quick credit repair',
        'Inquiry removal',
        'Card stacking and business lines of credit',
    ];

    public function handle(DemoDataset $dataset): int
    {
        $dataset->assertStorage();
        $preview = $this->option('dry-run');

        try {
            return DB::transaction(function () use ($preview): int {
                // The unique name includes rows outside the CRM. Check for conflicts before any writes.
                $entries = Service::withoutGlobalScope('demo')->lockForUpdate()
                    ->get(['id', 'name', 'normalized_name', 'active', 'is_demo']);
                $plan = [];
                foreach (self::SERVICES as $name) {
                    $key = $this->key($name);
                    $matches = $entries->filter(fn (Service $entry): bool => $this->key($entry->name) === $key
                        || $this->key($entry->normalized_name) === $key);
                    $entry = $matches->first();
                    if ($matches->count() > 1 || ($entry && (! $entry->is_demo
                        || $this->key($entry->name) !== $key || $this->key($entry->normalized_name) !== $key))) {
                        $this->error("Resolve the directory conflict for {$name} before continuing. No changes made.");

                        return self::FAILURE;
                    }
                    $plan[$name] = $entry;
                }

                foreach ($plan as $name => $entry) {
                    $action = $entry ? ($entry->active ? 'Already active' : 'Reactivate') : 'Create';
                    $this->line($action.' · '.$name.($entry ? " (#{$entry->id})" : ''));
                    if ($preview || $entry?->active) {
                        continue;
                    }
                    if ($entry) {
                        Service::whereKey($entry->id)->update(['active' => true]);
                    } else {
                        Service::create(['name' => $name, 'code' => 'demo-'.Str::uuid(), 'active' => true]);
                    }
                }

                $this->info($preview ? 'Preview only. No changes made.' : 'All four approved services are active.');

                return self::SUCCESS;
            });
        } catch (UniqueConstraintViolationException) {
            $this->error('A service name or code conflicts with another entry. No changes made.');

            return self::FAILURE;
        }
    }

    private function key(string $name): string
    {
        $name = str_replace('&', ' and ', Str::lower($name));

        return Str::squish(preg_replace('/[\p{Pd}.,_]+/u', ' ', $name));
    }
}
