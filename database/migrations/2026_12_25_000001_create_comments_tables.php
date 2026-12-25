<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Facebook/Instagram post a comment was made on, so the team and the AI know what it is about.
        Schema::create('comment_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('post_id', 120)->unique();
            $table->text('message')->nullable();
            $table->text('permalink')->nullable();
            $table->text('picture_url')->nullable();
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_post_id')->nullable()->constrained()->nullOnDelete();
            // Null for the first comment of a thread; replies point to it.
            $table->foreignId('root_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->string('channel', 20)->default('facebook');
            $table->string('comment_id', 120)->nullable()->unique();
            $table->string('direction', 3)->default('in');
            $table->string('sender_type', 20)->default('customer'); // customer, ai, agent, business_suite
            $table->string('author_id', 64)->nullable();
            $table->string('author_name')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('text')->nullable();
            $table->text('attachment_url')->nullable();
            $table->string('status', 20)->default('sent'); // sending, sent, failed (our own replies)
            $table->text('error')->nullable();
            $table->boolean('hidden')->default(false);
            $table->boolean('deleted')->default(false);
            $table->timestamp('commented_at')->nullable();

            // Thread state, kept on the first comment of the thread.
            $table->string('thread_status', 10)->default('open'); // open, done
            $table->boolean('needs_human')->default(false);
            $table->boolean('ai_stopped')->default(false);
            $table->timestamp('last_activity_at')->nullable();

            // Meta allows one private message per comment, within 7 days.
            $table->timestamp('private_replied_at')->nullable();
            $table->text('private_text')->nullable();
            $table->text('private_error')->nullable();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();

            $table->string('ai_model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->timestamps();

            $table->index(['root_id', 'thread_status', 'last_activity_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
        Schema::dropIfExists('comment_posts');
    }
};
