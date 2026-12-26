<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_training_examples', function (Blueprint $table) {
            $table->string('type', 20)->default('reply')->index(); // reply | followup
            $table->text('our_message')->nullable(); // follow-ups: what we had said before
            $table->unsignedBigInteger('message_id')->nullable()->unique(); // the follow-up that was judged
        });
    }

    public function down(): void
    {
        Schema::table('ai_training_examples', function (Blueprint $table) {
            $table->dropUnique(['message_id']);
            $table->dropIndex(['type']);
        });
        Schema::table('ai_training_examples', fn (Blueprint $table) => $table->dropColumn(['type', 'our_message', 'message_id']));
    }
};
