<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set once a label photo showed allergens, so a web search that finishes later keeps them.
        Schema::table('ai_lookups', fn (Blueprint $table) => $table->boolean('allergens_from_label')->default(false)->after('label_status'));
    }

    public function down(): void
    {
        Schema::table('ai_lookups', fn (Blueprint $table) => $table->dropColumn('allergens_from_label'));
    }
};
