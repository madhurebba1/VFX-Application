<?php

namespace App\Jobs;

use App\Models\Message;
use App\Notifications\ConversationMessageReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyConversationParticipants implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $messageId)
    {
    }

    public function handle(): void
    {
        $message = Message::query()->with(['conversation.users', 'sender'])->find($this->messageId);
        if ($message === null) {
            return;
        }

        foreach ($message->conversation->users as $user) {
            if ($user->id !== $message->sender_user_id) {
                $user->notify(new ConversationMessageReceived($message));
            }
        }
    }
}
