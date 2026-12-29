<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('demo_account')->nullable()->unique();
            $table->enum('role', ['employee', 'admin'])->default('employee');
            $table->boolean('active')->default(false);
        });

        Schema::create('demo_states', function (Blueprint $table) {
            $table->id();
            $table->string('target')->unique();
            $table->uuid('generation')->unique();
            $table->timestamps();
        });

        foreach (['brokers', 'services'] as $directory) {
            Schema::create($directory, function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->string('name');
                $table->string('normalized_name')->unique();
                $table->boolean('active')->default(true);
                $this->demoTimestamps($table);
            });
        }

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $this->snapshot($table);
            $this->demoTimestamps($table);
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $this->snapshot($table);
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('source', ['broker', 'direct', 'unknown']);
            $table->foreignId('broker_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->enum('stage', ['New lead', 'Pending', 'Closed', 'Completed'])->default('New lead');
            $table->dateTime('converted_at')->nullable();
            $table->dateTime('entered_at')->index();
            $table->text('next_action')->nullable();
            $table->date('next_action_date')->nullable()->index();
            $table->dateTime('parked_at')->nullable();
            $table->text('park_reason')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->text('note')->nullable();
            $table->uuid('request_key')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->unique(['creator_id', 'request_key']);
            $table->index(['owner_id', 'parked_at', 'converted_at', 'stage']);
            $this->demoTimestamps($table);
        });

        Schema::create('lead_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('type');
            $table->dateTime('occurred_at');
            $table->json('changes');
            $table->index(['lead_id', 'occurred_at', 'id']);
            $this->demoTimestamps($table);
        });

        Schema::create('personal_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('module')->default('leads');
            $table->string('name');
            $table->json('filters');
            $table->json('columns');
            $table->string('sort');
            $table->enum('direction', ['asc', 'desc']);
            $table->unique(['user_id', 'module', 'name']);
            $this->demoTimestamps($table);
        });
    }

    private function snapshot(Blueprint $table): void
    {
        $table->string('key')->unique();
        $table->string('walkthrough_key')->nullable()->index();
        $table->string('name');
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->string('normalized_email')->nullable()->index();
        $table->string('normalized_phone')->nullable()->index();
    }

    private function demoTimestamps(Blueprint $table): void
    {
        $table->boolean('is_demo')->default(false);
        $table->timestamps();
    }

    public function down(): void
    {
        $marked = DB::table('demo_states')->where('target', 'leviosa-demo')->exists();
        if ($marked && ! app()->environment('local', 'testing')) {
            throw new RuntimeException('Only local demo storage can be rolled back.');
        }

        foreach (['personal_views', 'lead_events', 'leads', 'contacts', 'services', 'brokers', 'demo_states'] as $table) {
            Schema::dropIfExists($table);
        }
        if ($marked) {
            DB::table('users')->whereIn('demo_account', ['alex', 'sam'])->delete();
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['demo_account']);
            $table->dropColumn(['demo_account', 'role', 'active']);
        });
    }
};
