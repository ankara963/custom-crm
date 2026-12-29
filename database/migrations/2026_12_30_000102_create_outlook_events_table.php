<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('outlook_events', function (Blueprint $table) {
            $table->id();
            // The referenced CRM rows can be replaced by a demo reset. Never cascade real activity.
            $table->uuid('generation');
            $table->char('account_key', 64);
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('deal_id')->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->string('direction', 12);
            $table->string('outcome', 12);
            $table->dateTime('occurred_at');
            $table->char('peer_key', 64);
            $table->text('customer_name');
            $table->char('correlation_key', 64)->nullable();
            $table->char('message_key', 64)->nullable();
            $table->char('graph_key', 64)->nullable();
            $table->char('conversation_key', 64)->nullable();
            $table->text('reply_ref')->nullable();
            $table->timestamps();
            $table->unique(['account_key', 'correlation_key']);
            $table->unique(['account_key', 'message_key']);
            $table->index(['account_key', 'graph_key']);
            $table->index(['generation', 'contact_id']);
            $table->index(['generation', 'lead_id']);
            $table->index(['account_key', 'conversation_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outlook_events');
    }
};
