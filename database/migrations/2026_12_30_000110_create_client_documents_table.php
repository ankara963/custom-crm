<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('signature_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->uuid('storage_key')->unique();
            $table->string('original_name');
            $table->string('media_type', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->string('original_category', 32);
            $table->string('category', 32);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['contact_id', 'deal_id', 'category']);
        });

        Schema::create('client_file_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('client_documents')->restrictOnDelete();
            $table->foreignId('sample_file_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->boolean('admin_only')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['contact_id', 'deal_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_file_events');
        Schema::dropIfExists('client_documents');
    }
};
