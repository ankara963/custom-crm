<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_calls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('task_revision')->nullable();
            $table->boolean('cold')->default(false);
            $table->enum('state', ['started', 'ended', 'finished', 'canceled', 'expired']);
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->dateTime('expires_at');
            $table->foreignId('interaction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
        $mysql = DB::getDriverName() === 'mysql';
        DB::statement($mysql
            ? "CREATE UNIQUE INDEX demo_calls_active_actor ON demo_calls (actor_id, (CASE WHEN state IN ('started', 'ended') THEN 1 END))"
            : "CREATE UNIQUE INDEX demo_calls_active_actor ON demo_calls (actor_id) WHERE state IN ('started', 'ended')");

        Schema::create('email_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('recipient');
            $table->string('subject');
            $table->text('body');
            $table->foreignId('quote_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('sent_interaction_id')->nullable()->unique()->constrained('interactions')->restrictOnDelete();
            $table->foreignId('reply_interaction_id')->nullable()->unique()->constrained('interactions')->restrictOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
        DB::statement($mysql
            ? 'CREATE UNIQUE INDEX email_drafts_open ON email_drafts (author_id, lead_id, (CASE WHEN sent_interaction_id IS NULL THEN 1 END))'
            : 'CREATE UNIQUE INDEX email_drafts_open ON email_drafts (author_id, lead_id) WHERE sent_interaction_id IS NULL');

        // Phase 2 wrote a manual origin by default. Only a matching activity event confirms it.
        DB::table('interactions')->where('is_demo', true)->whereIn('kind', ['call', 'email'])
            ->where('origin', 'manual')->whereNotExists(function ($query): void {
                $query->from('lead_events')->where('is_demo', true)->where('source_type', 'interaction')
                    ->whereColumn('source_id', 'interactions.id')->whereColumn('lead_events.type', 'interactions.kind')
                    ->whereColumn('lead_events.actor_id', 'interactions.recorded_by')->whereColumn('lead_events.lead_id', 'interactions.lead_id');
            })->update(['origin' => 'unknown']);
        DB::statement(<<<'SQL'
            UPDATE lead_events SET changes = json_set(changes, '$.Origin',
                COALESCE((SELECT CASE origin WHEN 'manual' THEN 'Manual' WHEN 'simulated' THEN 'Simulated' ELSE 'Unknown' END
                FROM interactions WHERE interactions.is_demo = 1 AND interactions.id = lead_events.source_id
                    AND interactions.lead_id = lead_events.lead_id AND interactions.kind = lead_events.type), 'Unknown'))
            WHERE is_demo = 1 AND type IN ('call', 'email') AND source_type = 'interaction' AND json_valid(changes)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('email_drafts');
        Schema::dropIfExists('demo_calls');
    }
};
