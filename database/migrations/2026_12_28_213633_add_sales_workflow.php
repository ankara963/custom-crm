<?php

use App\Support\SalesFixtures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql && Schema::hasTable('deals')) {
            // MySQL committed everything through the first four deal foreign keys before error 1824.
            if (! Schema::hasColumns('deals', ['current_quote_id', 'converted_by', 'lead_id'])
                || ! Schema::hasForeignKey('deals', ['converted_by'])
                || ! Schema::hasColumns('contacts', ['company', 'owner_id', 'version'])
                || ! Schema::hasColumns('lead_events', ['action_id', 'source_type', 'source_id'])
                || ! Schema::hasTable('action_receipts') || ! Schema::hasTable('tasks') || ! Schema::hasTable('interactions')) {
                throw new RuntimeException('Unexpected partial sales schema. Check the existing CRM tables before retrying.');
            }
            if (! Schema::hasIndex('deals', ['lead_id'], 'unique')) {
                Schema::table('deals', function (Blueprint $table): void {
                    $table->unique('lead_id');
                });
            }
        } else {
            $this->createSalesTables($mysql);
        }

        if (! $mysql || ! Schema::hasTable('quotes')) {
            $this->createQuotes();
        }
        if ($mysql && ! Schema::hasForeignKey('deals', ['current_quote_id'])) {
            Schema::table('deals', function (Blueprint $table): void {
                $table->foreign('current_quote_id')->references('id')->on('quotes')->restrictOnDelete();
            });
        }
        if ($mysql) {
            if (! Schema::hasIndex('quotes', 'quotes_one_draft')) {
                DB::statement("CREATE UNIQUE INDEX quotes_one_draft ON quotes (deal_id, (CASE WHEN status = 'draft' THEN 1 END))");
            }
        } else {
            DB::statement("CREATE UNIQUE INDEX quotes_one_draft ON quotes (deal_id) WHERE status = 'draft'");
        }
        Schema::create('quote_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->enum('kind', ['full', 'deposit', 'installment']);
            $table->unsignedBigInteger('amount_cents');
            $table->date('due_date');
            $table->unique(['quote_id', 'position']);
            $this->demoColumns($table);
        });
        if (! $mysql && DB::table('demo_states')->where('target', 'leviosa-demo')->exists()) {
            SalesFixtures::import();
        }
    }

    private function createSalesTables(bool $mysql): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('company')->nullable();
            $table->unsignedInteger('version')->default(1);
        });
        Schema::table('lead_events', function (Blueprint $table): void {
            $table->string('action_id')->nullable()->index();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
        });
        Schema::create('action_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('operation');
            $table->uuid('request_key');
            $table->string('fingerprint', 64);
            $table->json('result');
            $table->unique(['actor_id', 'operation', 'request_key']);
            $this->demoColumns($table);
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['call', 'task']);
            $table->string('subject');
            $table->foreignId('assignee_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('due_at');
            $table->enum('state', ['open', 'paused', 'completed', 'canceled'])->default('open');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('previous_task_id')->nullable()->unique()->constrained('tasks')->restrictOnDelete();
            $table->string('migration_key')->nullable()->unique();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('canceled_at')->nullable();
            $table->text('disposition')->nullable();
            $table->index(['assignee_id', 'state', 'due_at', 'id']);
            $table->index(['lead_id', 'state', 'due_at', 'id']);
            $this->demoColumns($table);
        });
        Schema::create('interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->enum('kind', ['call', 'email', 'note']);
            $table->string('direction')->nullable();
            $table->string('subject')->nullable();
            $table->string('outcome')->nullable();
            $table->text('summary')->nullable();
            $table->foreignId('participant_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('origin')->default('manual');
            $table->index(['lead_id', 'occurred_at', 'id']);
            $this->demoColumns($table);
        });
        Schema::create('deals', function (Blueprint $table) use ($mysql): void {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('converted_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('converted_at');
            $currentQuote = $table->foreignId('current_quote_id')->nullable();
            if (! $mysql) {
                $currentQuote->constrained('quotes')->restrictOnDelete();
            }
            $table->unsignedInteger('version')->default(1);
            $this->demoColumns($table);
        });
    }

    private function createQuotes(): void
    {
        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedInteger('revision')->default(1);
            $table->enum('status', ['draft', 'given'])->default('draft');
            $table->unsignedBigInteger('amount_cents');
            $table->enum('payment_type', ['full', 'installments']);
            $table->text('private_notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('given_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('channel')->nullable();
            $table->dateTime('given_at')->nullable();
            $table->unique(['deal_id', 'version']);
            $this->demoColumns($table);
        });
    }

    private function demoColumns(Blueprint $table): void
    {
        $table->boolean('is_demo')->default(false);
        $table->timestamps();
    }

    public function down(): void
    {
        // Remove only the fixture history and projection added by this migration.
        DB::table('lead_events')->where('is_demo', true)->whereIn('action_id', [
            'demo-converted-1', 'demo-converted-2', 'demo-converted-3',
            'demo-given-1', 'demo-given-2', 'demo-given-3', 'demo-task_scheduled-1',
        ])->whereIn('type', ['converted', 'given', 'task_scheduled'])->delete();
        DB::table('lead_events')->where('is_demo', true)->where('type', 'pending')->where('action_id', 'like', 'demo-given-%')->update(['type' => 'updated']);
        $jo = DB::table('leads')->where('is_demo', true)->where('key', 'demo-jo')->first();
        if ($jo && $jo->next_action === 'Follow up on the quote') {
            $prior = DB::table('tasks')->where('lead_id', $jo->id)->where('migration_key', 'like', 'intake-%')->first();
            DB::table('leads')->where('id', $jo->id)->update([
                'next_action' => $prior?->subject,
                'next_action_date' => $prior ? CarbonImmutable::parse($prior->due_at, 'UTC')->setTimezone(config('leviosa.timezone'))->toDateString() : null,
            ]);
        }
        if (DB::getDriverName() === 'mysql') {
            Schema::table('deals', function (Blueprint $table): void {
                $table->dropForeign(['current_quote_id']);
            });
        } else {
            DB::table('deals')->update(['current_quote_id' => null]);
        }
        DB::table('tasks')->update(['previous_task_id' => null]);
        foreach (['quote_rows', 'quotes', 'deals', 'interactions', 'tasks', 'action_receipts'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('lead_events', function (Blueprint $table): void {
            $table->dropIndex(['action_id']);
            $table->dropColumn(['action_id', 'source_type', 'source_id']);
        });
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn(['company', 'version']);
        });
    }
};
