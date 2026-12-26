<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // On for every page, as before: the main switch in AI settings still decides first.
        Schema::table('pages', fn (Blueprint $table) => $table->boolean('followups_enabled')->default(true));
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('followups_enabled'));
    }
};
