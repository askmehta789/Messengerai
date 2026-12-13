<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Instagram professional account linked to each Facebook Page.
        Schema::table('pages', function (Blueprint $table) {
            $table->string('ig_account_id')->nullable()->after('page_id')->index();
            $table->string('ig_username')->nullable()->after('ig_account_id');
            $table->text('ig_picture_url')->nullable()->after('ig_username');
        });

        // A customer has a different id on Messenger and Instagram, so each channel is its own conversation.
        // The new unique index is created before the old one is dropped: on MySQL the old
        // (page_id, psid) index also serves the page_id foreign key, and MySQL refuses to drop
        // it until another index starting with page_id exists.
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('channel')->default('messenger')->after('page_id');
            $table->unique(['page_id', 'channel', 'psid']);
            $table->index('channel');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['page_id', 'psid']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unique(['page_id', 'psid']);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['page_id', 'channel', 'psid']);
            $table->dropIndex(['channel']);
            $table->dropColumn('channel');
        });
        Schema::table('pages', function (Blueprint $table) {
            $table->dropIndex(['ig_account_id']);
            $table->dropColumn(['ig_account_id', 'ig_username', 'ig_picture_url']);
        });
    }
};
