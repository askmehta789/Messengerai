<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Credit every past order to the person in its page's sales group (pages without one keep their current value). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('orders')->distinct()->pluck('page_id') as $pageId) {
            $salesperson = Page::salespersonFor((int) $pageId);
            if ($salesperson) {
                DB::table('orders')->where('page_id', $pageId)->update(['salesperson_id' => $salesperson]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the previous values were automatic too.
    }
};