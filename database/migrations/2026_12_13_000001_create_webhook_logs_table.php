<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A short history of what Meta sent to the webhook, for the Diagnostics screen.
        // Holds ids and event types only, never message text.
        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('object')->nullable();      // page | instagram | ...
            $table->string('result');                  // processed | ignored | invalid_signature | error
            $table->json('entries')->nullable();       // [{id, page, events: [...]}]
            $table->text('detail')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');
    }
};
