<?php

use App\Support\BillingFixtures;
use App\Support\DemoDataset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            // MySQL commits DDL before it checks the deployment user's trigger privileges.
            if (! Schema::hasForeignKey('allocations', ['invoice_id', 'due_id'])) {
                $this->createBillingTables();
            }
            $this->installMySqlConstraints();
            DB::table('invoice_counters')->insertOrIgnore(['is_demo' => true, 'last_number' => 0]);

            return;
        }

        $this->createBillingTables();
        $this->installSqliteConstraints();
        if (DB::table('demo_states')->where('target', DemoDataset::TARGET)->exists()) {
            BillingFixtures::import();
        }
    }

    private function createBillingTables(): void
    {
        Schema::table('deals', function (Blueprint $table): void {
            $table->foreignId('accepted_quote_id')->nullable()->constrained('quotes')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('close_cause')->nullable();
            $table->unsignedBigInteger('accepted_total_cents')->nullable();
            $table->foreignId('accepted_service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->string('accepted_service_name')->nullable();
            $table->string('accepted_source')->nullable();
            $table->foreignId('accepted_broker_id')->nullable()->constrained('brokers')->restrictOnDelete();
            $table->string('accepted_broker_name')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('completion_note')->nullable();
            $table->string('billing_gap')->nullable();
        });
        Schema::create('signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('reference');
            $table->dateTime('occurred_at');
            $this->demoColumns($table);
        });
        Schema::create('invoice_counters', function (Blueprint $table): void {
            $table->boolean('is_demo')->primary();
            $table->unsignedBigInteger('last_number');
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->restrictOnDelete();
            $table->string('number')->unique();
            $table->foreignId('quote_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quote_version');
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->string('customer_name');
            $table->string('service_name');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->date('issued_on');
            $table->string('currency', 3)->default('USD');
            $table->unsignedBigInteger('total_cents');
            $this->demoColumns($table);
        });
        Schema::create('invoice_dues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->enum('kind', ['full', 'deposit', 'installment']);
            $table->date('due_date');
            $table->unsignedBigInteger('amount_cents');
            $table->unique(['invoice_id', 'position']);
            $table->unique(['invoice_id', 'id']);
            $this->demoColumns($table);
        });
        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->date('received_on');
            $table->string('reference');
            $table->uuid('request_key');
            $table->unique(['actor_id', 'request_key']);
            $table->unique(['invoice_id', 'id']);
            $this->demoColumns($table);
        });
        Schema::create('allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id');
            $table->foreignId('receipt_id');
            $table->foreignId('due_id');
            $table->unsignedBigInteger('amount_cents');
            $table->unique(['receipt_id', 'due_id']);
            $table->foreign(['invoice_id', 'receipt_id'])->references(['invoice_id', 'id'])->on('receipts')->restrictOnDelete();
            $table->foreign(['invoice_id', 'due_id'])->references(['invoice_id', 'id'])->on('invoice_dues')->restrictOnDelete();
            $this->demoColumns($table);
        });
    }

    private function installMySqlConstraints(): void
    {
        $triggers = DB::table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', DB::getDatabaseName())->pluck('TRIGGER_NAME');
        foreach (['invoices', 'invoice_dues', 'receipts', 'allocations', 'signatures'] as $table) {
            if ($table !== 'signatures' && ! $triggers->contains($table.'_positive')) {
                $value = $table === 'invoices' ? 'total_cents' : 'amount_cents';
                DB::statement("CREATE TRIGGER {$table}_positive BEFORE INSERT ON {$table} FOR EACH ROW
                    BEGIN IF NEW.{$value} < 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Expected positive integer cents'; END IF; END");
            }
            if (! $triggers->contains($table.'_immutable')) {
                DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE ON {$table} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Billing evidence is immutable'");
            }
        }

        // A NULL key part allows multiple entries outside the protected set.
        if (! Schema::hasIndex('lead_events', 'one_sale_stage')) {
            DB::statement("CREATE UNIQUE INDEX one_sale_stage ON lead_events
                (lead_id, type, (CASE WHEN type IN ('closed', 'completed') AND is_demo = 1 THEN 1 END))");
        }
        if (! Schema::hasIndex('lead_events', 'one_payment_event')) {
            DB::statement("CREATE UNIQUE INDEX one_payment_event ON lead_events
                (type, source_type, source_id, (CASE WHEN type IN ('receipt', 'signature') AND is_demo = 1 THEN 1 END))");
        }
    }

    private function installSqliteConstraints(): void
    {
        // SQLite stores arbitrary values in INTEGER columns unless explicitly checked.
        foreach (['invoices', 'invoice_dues', 'receipts', 'allocations'] as $table) {
            $value = $table === 'invoices' ? 'total_cents' : 'amount_cents';
            DB::statement("CREATE TRIGGER {$table}_positive BEFORE INSERT ON {$table}
                WHEN typeof(NEW.{$value}) != 'integer' OR NEW.{$value} < 1
                BEGIN SELECT RAISE(ABORT, 'Expected positive integer cents'); END");
        }
        foreach (['invoices', 'invoice_dues', 'receipts', 'allocations', 'signatures'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE ON {$table}
                BEGIN SELECT RAISE(ABORT, 'Billing evidence is immutable'); END");
        }
        DB::statement("CREATE UNIQUE INDEX one_sale_stage ON lead_events(lead_id, type)
            WHERE type IN ('closed', 'completed') AND is_demo = 1");
        DB::statement("CREATE UNIQUE INDEX one_payment_event ON lead_events(type, source_type, source_id)
            WHERE type IN ('receipt', 'signature') AND is_demo = 1");
    }

    private function demoColumns(Blueprint $table): void
    {
        $table->boolean('is_demo')->default(false);
        $table->timestamps();
    }

    public function down(): void
    {
        Schema::table('lead_events', function (Blueprint $table): void {
            $table->dropUnique('one_payment_event');
            $table->dropUnique('one_sale_stage');
        });
        DB::table('lead_events')->where('is_demo', true)->where('action_id', 'like', 'demo-billing-%')
            ->whereIn('type', ['receipt', 'signature'])->delete();
        DB::table('lead_events')->where('is_demo', true)->where('action_id', 'like', 'demo-billing-%')
            ->whereIn('type', ['closed', 'completed'])
            ->update(['type' => 'updated', 'source_id' => null, 'source_type' => null, 'action_id' => null,
                'changes' => DB::raw('json_remove(changes, \'$."Invoice ID"\')')]);
        foreach (['allocations', 'receipts', 'invoice_dues', 'signatures', 'invoices', 'invoice_counters'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('deals', function (Blueprint $table): void {
            foreach (['accepted_quote_id', 'closed_by', 'completed_by', 'accepted_service_id', 'accepted_broker_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['closed_at', 'close_cause', 'accepted_total_cents', 'accepted_service_name', 'accepted_source',
                'accepted_broker_name', 'completed_at', 'completion_note', 'billing_gap']);
        });
    }
};
