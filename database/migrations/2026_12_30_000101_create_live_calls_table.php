<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_calls', function (Blueprint $table): void {
            $table->id();
            // No cascading foreign keys to the resettable rehearsal dataset.
            $table->uuid('generation');
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('deal_id')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->unsignedInteger('task_revision')->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->string('caller');
            $table->string('recipient');
            $table->string('phone', 40);
            $table->uuid('call_key')->unique();
            $table->string('account', 100);
            $table->string('provider_id', 150)->nullable();
            $table->unique(['account', 'provider_id']);
            $table->string('state', 24);
            $table->dateTime('started_at');
            $table->dateTime('connected_at')->nullable();
            $table->dateTime('end_requested_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->dateTime('followed_up_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('callback_task_id')->nullable();
            $table->timestamps();
            $table->index(['generation', 'lead_id', 'id']);
            $table->index(['generation', 'contact_id']);
            $table->index(['generation', 'actor_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_calls');
    }
};
