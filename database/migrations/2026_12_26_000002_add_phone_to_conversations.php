<?php

use App\Services\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('customer_pic');
            // When the customer sent it; emptied once an order is saved or the team has called.
            $table->timestamp('phone_at')->nullable()->index()->after('phone');
        });

        // Numbers sent in the last 14 days. Older customers are unlikely to still be waiting for a call.
        DB::table('messages')->where('direction', 'in')->whereNotNull('text')->where('created_at', '>=', now()->subDays(14))
            ->select('id', 'conversation_id', 'text', 'sent_at', 'created_at')
            ->chunkById(1000, function ($messages) {
                foreach ($messages as $m) {
                    if ($phone = PhoneNumber::find($m->text)) {
                        DB::table('conversations')->where('id', $m->conversation_id)
                            ->update(['phone' => $phone, 'phone_at' => $m->sent_at ?? $m->created_at]);
                    }
                }
            });

        // Not waiting: closed, labelled as ordered, or with an order from about that time or later.
        DB::table('conversations')->whereNotNull('phone_at')->select('id', 'status', 'labels', 'phone_at')
            ->chunkById(500, function ($chats) {
                $orders = DB::table('orders')->whereIn('conversation_id', $chats->pluck('id'))
                    ->groupBy('conversation_id')->selectRaw('conversation_id, max(created_at) as newest')->pluck('newest', 'conversation_id');
                $handled = $chats->filter(fn ($c) => $c->status === 'done'
                    || array_intersect((array) json_decode($c->labels ?? '[]', true), ['Ordered', 'Delivered'])
                    || (isset($orders[$c->id]) && strtotime($orders[$c->id]) >= strtotime($c->phone_at) - 3 * 86400));
                DB::table('conversations')->whereIn('id', $handled->pluck('id'))->update(['phone_at' => null]);
            });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['phone_at']);
            $table->dropColumn(['phone', 'phone_at']);
        });
    }
};
