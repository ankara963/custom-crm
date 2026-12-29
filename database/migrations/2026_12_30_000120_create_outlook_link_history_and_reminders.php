<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlook_link_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('outlook_events')->restrictOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->json('previous');
            $table->json('current');
            $table->dateTime('created_at');
        });

        Schema::create('outlook_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('outlook_events')->restrictOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->dateTime('deadline');
            $table->dateTime('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['actor_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlook_reminders');
        Schema::dropIfExists('outlook_link_history');
    }
};
