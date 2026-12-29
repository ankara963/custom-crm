<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->boolean('sales_follow_up')->default(false));
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dateTime('do_not_contact_at')->nullable();
        });
        Schema::table('quotes', function (Blueprint $table): void {
            $table->dateTime('declined_at')->nullable();
        });
        Schema::table('deals', function (Blueprint $table): void {
            $table->enum('follow_up_status', ['active', 'declined', 'postponed'])->default('active');
            $table->dateTime('follow_up_at')->nullable();
            $table->text('follow_up_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('sales_follow_up'));
        Schema::table('deals', fn (Blueprint $table) => $table->dropColumn(['follow_up_status', 'follow_up_at', 'follow_up_reason']));
        Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn('declined_at'));
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('do_not_contact_at'));
    }
};
