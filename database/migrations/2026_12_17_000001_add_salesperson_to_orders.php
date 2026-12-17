<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('salesperson_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
        });

        // Fill in past orders: whoever created the order, otherwise the page's only agent.
        DB::table('orders')->whereNotNull('user_id')->update(['salesperson_id' => DB::raw('user_id')]);
        foreach (DB::table('orders')->whereNull('salesperson_id')->distinct()->pluck('page_id') as $pageId) {
            $agents = Page::agentIdsFor((int) $pageId);
            if (count($agents) === 1) {
                DB::table('orders')->whereNull('salesperson_id')->where('page_id', $pageId)->update(['salesperson_id' => $agents[0]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('salesperson_id');
        });
    }
};
