<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // Meta's full answer to a refused message: code, subcode, trace id.
            $table->json('error_details')->nullable();
            $table->unsignedTinyInteger('retries')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['error_details', 'retries']);
        });
    }
};
