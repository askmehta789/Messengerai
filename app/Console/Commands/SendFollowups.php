<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Setting;
use App\Services\ReplySender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Nudges customers who went quiet after messaging in, with one follow-up
 * each time they go quiet. Meant to be run every few minutes from a cron job
 * (this shared host has no queue worker, so there is no scheduler either).
 */
class SendFollowups extends Command
{
    protected $signature = 'conversations:send-followups';

    protected $description = 'Send one follow-up message to conversations that have gone quiet';

    public function handle(ReplySender $sender): int
    {
        if (Setting::get('followup_enabled') !== '1') {
            return self::SUCCESS;
        }

        $message = trim((string) Setting::get('followup_message'));
        if ($message === '') {
            return self::SUCCESS;
        }

        $minutes = max(5, (int) Setting::get('followup_after_minutes'));

        $conversations = Conversation::with('page')
            ->dueForFollowup($minutes)
            ->get()
            ->filter(fn (Conversation $c) => $c->page && $c->withinReplyWindow());

        $sent = 0;
        foreach ($conversations as $conversation) {
            try {
                $sender->send($conversation, $message, 'followup');
                $conversation->update(['followup_sent_at' => now()]);
                $this->line("Followed up: conversation #{$conversation->id}");
                $sent++;
            } catch (Throwable $e) {
                Log::error('Follow-up send failed', ['conversation' => $conversation->id, 'error' => $e->getMessage()]);
                $this->error("Conversation #{$conversation->id}: {$e->getMessage()}");
            }
        }

        $this->info("Sent {$sent} follow-up(s).");

        return self::SUCCESS;
    }
}
