<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_product', function (Blueprint $table) {
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['page_id', 'product_id']);
        });

        // Carry over each product's single page into the new pivot before dropping the column.
        DB::table('products')->whereNotNull('page_id')->select('id', 'page_id')
            ->orderBy('id')->get()
            ->each(fn ($row) => DB::table('page_product')->insert([
                'page_id' => $row->page_id,
                'product_id' => $row->id,
            ]));

        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['page_id']);
            $table->dropColumn('page_id');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('page_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        DB::table('page_product')->select('page_id', 'product_id')->orderBy('product_id')->get()
            ->groupBy('product_id')
            ->each(fn ($rows, $productId) => DB::table('products')->where('id', $productId)
                ->update(['page_id' => $rows->first()->page_id]));

        Schema::dropIfExists('page_product');
    }
};
