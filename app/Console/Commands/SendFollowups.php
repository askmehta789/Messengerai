<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Setting;
use App\Services\Ai\AiResponder;
use App\Services\ReplyRetrier;
use App\Services\ReplySender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One follow-up, written by the AI, for customers who read our last message but did not
 * answer. Meant to be run every few minutes from a cron job (this shared host has no
 * queue worker, so there is no scheduler either).
 */
class SendFollowups extends Command
{
    /** Customers are not messaged at night: follow-ups wait until the morning. */
    private const FROM_HOUR = 8;

    private const UNTIL_HOUR = 21;

    protected $signature = 'conversations:send-followups {--limit=40 : most follow-ups to send in one run}';

    protected $description = 'Send one AI follow-up to customers who read the last message but did not answer';

    public function handle(ReplySender $sender, AiResponder $responder, ReplyRetrier $retrier): int
    {
        // Runs day and night, also with follow-ups off: these customers are waiting for an answer.
        $retried = $retrier->run();
        $this->info("Refused replies: {$retried['sent']} sent now, {$retried['flagged']} left to the team.");

        if (Setting::get('followup_enabled') !== '1' || now()->hour < self::FROM_HOUR || now()->hour >= self::UNTIL_HOUR) {
            return self::SUCCESS;
        }

        $minutes = max(5, (int) Setting::get('followup_after_minutes'));
        $sent = 0;

        foreach (Conversation::dueForFollowup($minutes)->orderBy('read_at')->pluck('id') as $id) {
            if ($sent >= (int) $this->option('limit')) {
                break;
            }
            // A run can take minutes: switching follow-ups off stops it at the next chat.
            Setting::flushCache();
            if (Setting::get('followup_enabled') !== '1') {
                break;
            }
            $conversation = Conversation::with('page')->find($id);
            // Chats the team is handling (AI off or paused) are left to the team.
            if (! $conversation?->page || ! $conversation->aiActive()) {
                continue;
            }
            // Switched off for this page. Not claimed, so it can still go out when switched on in time.
            if (! $conversation->page->followups_enabled) {
                continue;
            }
            // Meta restricts this page: automatic extra messages rest, answers to customers do not.
            // Not claimed, so the follow-up can still go out when the pause ends in time.
            if ($conversation->page->followupsPausedUntil()) {
                continue;
            }
            // Claim it first: a second run, or an answer that just came in, must not lead to an extra message.
            if (! Conversation::whereKey($id)->dueForFollowup($minutes)->update(['followup_sent_at' => now()])) {
                continue;
            }

            try {
                $result = $responder->followUp($conversation);
                if ($result === null) {
                    $this->line("Conversation #{$id}: no follow-up needed.");

                    continue;
                }
                // The customer may have written while the AI was thinking.
                if (Conversation::whereKey($id)->whereNotNull('read_at')->doesntExist()) {
                    continue;
                }
                $message = $sender->send($conversation->refresh(), AiResponder::clean($result->text), 'followup', null, $result);
                if ($message->status === 'sent') {
                    $sent++;
                }
            } catch (Throwable $e) {
                Log::error('Follow-up failed', ['conversation' => $id, 'error' => $e->getMessage()]);
                $this->error("Conversation #{$id}: {$e->getMessage()}");
            }
        }

        $this->info("Sent {$sent} follow-up(s).");

        return self::SUCCESS;
    }
}
