<?php

use App\Services\OrderDetails;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // When the customer who sent a phone number also gave a name or an address.
            $table->timestamp('details_at')->nullable()->after('phone_seen_at');
        });

        // The numbers already waiting: look at what these customers wrote around their number.
        DB::table('conversations')->whereNotNull('phone_at')->select('id', 'phone_at')
            ->chunkById(200, function ($chats) {
                foreach ($chats as $chat) {
                    $from = date('Y-m-d H:i:s', strtotime($chat->phone_at) - 3 * 86400);
                    $found = DB::table('messages')->where('conversation_id', $chat->id)->where('direction', 'in')
                        ->where('sent_at', '>=', $from)->whereNotNull('text')->orderBy('id')->get(['text', 'sent_at'])
                        ->first(fn ($m) => OrderDetails::in($m->text));
                    if ($found) {
                        DB::table('conversations')->where('id', $chat->id)->update(['details_at' => $found->sent_at]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('details_at');
        });
    }
};
