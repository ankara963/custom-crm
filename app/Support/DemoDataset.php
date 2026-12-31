<?php

namespace App\Support;

use App\Models\Broker;
use App\Models\ClientDocument;
use App\Models\ClientFileEvent;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Interaction;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\PersonalView;
use App\Models\Quote;
use App\Models\QuoteRow;
use App\Models\Service;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class DemoDataset
{
    public const TARGET = 'leviosa-demo';

    private const BROKERS = [
        'getzy' => 'Getzy',
        'aharon' => 'Aharon',
        'chaim-herman' => 'Chaim Herman',
        'nissi' => 'Nissi',
    ];

    private const SERVICES = [
        'card-relief' => 'Maxed-out credit card relief',
        'credit-repair' => 'Quick credit repair',
        'inquiry-removal' => 'Inquiry removal',
        'business-credit' => 'Card stacking and business lines of credit',
    ];

    public function supportsSamples(): bool
    {
        return DB::getDriverName() === 'sqlite' && app()->environment('local', 'testing');
    }

    public function assertStorage(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'mysql') {
            return;
        }

        $database = $connection->getDatabaseName();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The CRM requires MySQL or a dedicated local SQLite database.');
        }
        if ($database !== ':memory:') {
            $database = $connection->selectOne('PRAGMA database_list')->file;
        }
        $test = app()->environment('testing') && ($database === ':memory:' || basename($database) === self::TARGET.'.sqlite');
        $local = app()->environment('local') && realpath(database_path(self::TARGET.'.sqlite')) !== false
            && realpath($database) === realpath(database_path(self::TARGET.'.sqlite'))
            && ! is_link(database_path(self::TARGET.'.sqlite'));

        if (! ($test || $local)) {
            throw new RuntimeException('Use the dedicated local leviosa-demo.sqlite database or the isolated test database.');
        }
    }

    public function seed(): void
    {
        $this->assertStorage();
        DB::transaction(function (): void {
            if (DemoState::query()->where('target', self::TARGET)->exists()) {
                return;
            }

            DemoState::create(['target' => self::TARGET, 'generation' => Str::uuid()->toString()]);
            foreach (['alex' => 'admin', 'sam' => 'employee'] as $account => $role) {
                User::forceCreate([
                    'demo_account' => $account,
                    'name' => ucfirst($account),
                    'email' => $account.'@example.test',
                    'role' => $role,
                    'active' => true,
                    'password' => Str::random(48),
                ]);
            }
            if ($this->supportsSamples()) {
                $this->fixtures();
            }
        });
    }

    public function reset(): void
    {
        $this->assertStorage();
        if (! $this->supportsSamples()) {
            throw new RuntimeException('Sample resets are restricted to the local SQLite demo.');
        }

        DB::transaction(function (): void {
            $state = DemoState::query()->where('target', self::TARGET)->lockForUpdate()->first();
            if (! $state) {
                throw new RuntimeException('Demo marker missing. No data was reset.');
            }
            $generation = $state->generation;
            $state->update(['generation' => Str::uuid()->toString()]);
            if (Str::isUuid($generation)) {
                DB::afterCommit(fn () => Storage::disk('client-documents')->deleteDirectory(LeadIntake::directory($generation)));
            }
            if (Schema::hasTable('client_documents')) {
                $keys = ClientDocument::pluck('storage_key')->all();
                ClientFileEvent::query()->delete();
                ClientDocument::query()->delete();
                if ($keys) {
                    DB::afterCommit(fn () => Storage::disk('client-documents')->delete($keys));
                }
            }
            DB::table('action_receipts')->where('is_demo', true)->delete();
            foreach (['demo_calls', 'email_drafts', 'sample_files', 'allocations', 'receipts', 'invoice_dues', 'signatures', 'invoices', 'invoice_counters'] as $table) {
                DB::table($table)->where('is_demo', true)->delete();
            }
            Deal::whereNotNull('accepted_quote_id')->update(['accepted_quote_id' => null]);
            Task::whereNotNull('previous_task_id')->update(['previous_task_id' => null]);
            Deal::whereNotNull('current_quote_id')->update(['current_quote_id' => null]);
            foreach ([Interaction::class, Task::class, QuoteRow::class, Quote::class, Deal::class, PersonalView::class, LeadEvent::class, Lead::class, Contact::class, Broker::class, Service::class] as $model) {
                $model::query()->where('is_demo', true)->delete();
            }
            $this->fixtures();
        });
    }

    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, config('leviosa.timezone'))->utc();
    }

    private function fixtures(): void
    {
        $alex = User::where('demo_account', 'alex')->sole();
        $sam = User::where('demo_account', 'sam')->sole();
        $created = $this->at('2026-12-01 09:00');
        foreach ([Broker::class => self::BROKERS, Service::class => self::SERVICES] as $model => $directory) {
            $id = 0;
            foreach ($directory as $code => $name) {
                $model::forceCreate([
                    'id' => ++$id, 'name' => $name, 'code' => $code, 'active' => true,
                    'created_at' => $created, 'updated_at' => $created,
                ]);
            }
        }

        $people = [
            ['maya', 'Maya Torres', 3, 2, $alex, '2026-12-07 09:00', [
                'Pending' => '2026-12-08 11:00', 'Closed' => '2026-12-09 13:00', 'Completed' => '2026-12-15 14:00',
            ]],
            ['eli', 'Eli Reed', 2, 4, $alex, '2027-01-01 08:00', [
                'Pending' => '2027-01-01 09:00', 'Closed' => '2027-01-02 11:00',
            ]],
            ['jo', 'Jo Park', 1, null, $sam, '2027-01-12 08:00', ['Pending' => '2027-01-12 10:00']],
            ['rae', 'Rae Lin', 4, 3, $sam, '2027-01-14 09:00', []],
        ];

        foreach ($people as $i => [$key, $name, $service, $broker, $owner, $date, $progress]) {
            $id = $i + 1;
            $time = $this->at($date);
            $snapshot = [
                'name' => $name, 'email' => $key.'@example.test', 'phone' => sprintf('+1 202 555 01%02d', $id),
                'walkthrough_key' => $key,
            ];
            Contact::forceCreate($snapshot + [
                'id' => $id, 'key' => 'demo-contact-'.$key, 'created_at' => $time, 'updated_at' => $time,
            ]);
            $this->inquiry($id, $key, $snapshot + ['contact_id' => $id], $service, $broker, $sam, $owner, $time, $progress);
        }

        $names = [
            'Ada Reyes', 'Jon Bell', 'Ivy Hall', 'Noah Liu', 'Emi Owen', 'Jude Clark', 'Ari Silva', 'Eva Wright', 'Theo Price', 'Idris Grant',
            'Jess Adler', 'Drew Cole', 'Uma Foster', 'Finn Cruz', 'Eve Brooks', 'Milo King', 'Ren Patel', 'Lena Kim', 'Kai Morgan', 'Zoe Ford',
        ];
        foreach ($names as $i => $name) {
            $id = $i + 5;
            $time = $this->at('2027-01-03 09:00')->addHours($i * 15);
            $this->inquiry($id, 'background-'.($i + 1), [
                'name' => $name,
                'email' => Str::slug($name, '.').'@example.test',
                'phone' => sprintf('+1 202 555 01%02d', $id),
                'next_action' => $i % 3 === 0 ? null : ['Review intake', 'Confirm service', 'Call back', 'Check availability'][$i % 4],
                'next_action_date' => $i % 3 === 0 ? null : '2027-01-'.(15 + $i % 5),
            ], $i % 4 + 1, $i % 5 === 0 ? null : $i % 4 + 1, $i % 3 === 0 ? $alex : $sam, $i % 3 === 1 ? $alex : $sam, $time, []);
        }
        SalesFixtures::import();
        if (Schema::hasTable('invoices')) {
            BillingFixtures::import();
        }
        if (Schema::hasTable('sample_files')) {
            FileFixtures::import();
        }
    }

    /**
     * @param  array<string,mixed>  $snapshot
     * @param  array<string,string>  $progress
     */
    private function inquiry(int $id, string $key, array $snapshot, int $service, ?int $broker, User $creator, User $owner, CarbonImmutable $time, array $progress): void
    {
        $lead = Lead::forceCreate($snapshot + [
            'id' => $id, 'key' => 'demo-'.$key, 'service_id' => $service, 'broker_id' => $broker,
            'source' => $broker ? 'broker' : 'direct', 'creator_id' => $creator->id, 'owner_id' => $owner->id,
            'stage' => array_key_last($progress) ?? 'New lead', 'entered_at' => $time,
            'converted_at' => $progress ? $this->at($progress['Pending']) : null,
            'created_at' => $time, 'updated_at' => $progress ? $this->at(end($progress)) : $time,
        ]);
        $stage = null;
        $eventId = $id * 10;
        foreach (['New lead' => null] + $progress as $next => $date) {
            $when = $date ? $this->at($date) : $time;
            $changes = ['Stage' => ['old' => $stage, 'new' => $next]];
            if (! $stage) {
                $changes['Owner'] = ['old' => null, 'new' => $owner->name, 'new_id' => $owner->id];
                $changes['Referred by'] = ['old' => null, 'new' => $broker ? array_values(self::BROKERS)[$broker - 1] : 'Direct'];
            }
            LeadEvent::forceCreate([
                'id' => ++$eventId, 'lead_id' => $lead->id, 'actor_id' => $stage ? $owner->id : $creator->id,
                'type' => $stage ? 'updated' : 'created', 'changes' => $changes,
                'occurred_at' => $when, 'created_at' => $when, 'updated_at' => $when,
            ]);
            $stage = $next;
        }
    }
}
