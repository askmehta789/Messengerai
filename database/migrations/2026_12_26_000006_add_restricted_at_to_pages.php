<?php

use App\Services\MetaApiException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last time Meta answered "You are temporarily restricted from sending messages".
        Schema::table('pages', fn (Blueprint $table) => $table->timestamp('restricted_at')->nullable());

        DB::table('messages')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('messages.error_details', 'like', '%'.MetaApiException::RESTRICTED.'%')
            ->where('messages.sent_at', '>', now()->subDay())
            ->groupBy('conversations.page_id')
            ->selectRaw('conversations.page_id, max(messages.sent_at) as at')
            ->get()
            ->each(fn ($row) => DB::table('pages')->where('id', $row->page_id)->update(['restricted_at' => $row->at]));
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('restricted_at'));
    }
};
