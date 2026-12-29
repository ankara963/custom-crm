<?php

use App\Support\FileFixtures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sample_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('template');
            $table->string('category');
            $table->enum('source', ['sample', 'generated']);
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['contact_id', 'deal_id', 'category']);
        });

        if (DB::table('demo_states')->where('target', 'leviosa-demo')->exists()) {
            FileFixtures::import();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_files');
    }
};
