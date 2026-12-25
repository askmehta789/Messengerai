<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // When a person first saw the phone number; an AI reply does not count.
            $table->timestamp('phone_seen_at')->nullable()->after('phone_at');
        });

        // Seen already: someone of the team wrote in the chat after the number arrived.
        DB::table('conversations')->whereNotNull('phone_at')->select('id', 'phone_at')
            ->chunkById(500, function ($chats) {
                $answered = DB::table('messages')->whereIn('conversation_id', $chats->pluck('id'))
                    ->where('direction', 'out')->whereIn('sender_type', ['agent', 'business_suite'])->where('status', 'sent')
                    ->groupBy('conversation_id')->selectRaw('conversation_id, max(coalesce(sent_at, created_at)) as newest')->pluck('newest', 'conversation_id');
                foreach ($chats as $c) {
                    if (isset($answered[$c->id]) && strtotime($answered[$c->id]) >= strtotime($c->phone_at)) {
                        DB::table('conversations')->where('id', $c->id)->update(['phone_seen_at' => $answered[$c->id]]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn('phone_seen_at'));
    }
};
