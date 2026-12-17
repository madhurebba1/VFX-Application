<?php

namespace App\Services;

use App\Jobs\NotifyConversationParticipants;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConversationService
{
    /**
     * @param  array<int, int>  $participantIds
     */
    public function open(User $actor, array $participantIds, ?int $projectId, ?string $subject): Conversation
    {
        $ids = collect($participantIds)->push($actor->id)->unique()->values();
        if ($ids->count() < 2) {
            throw ValidationException::withMessages([
                'participant_ids' => ['A conversation needs another participant.'],
            ]);
        }

        $users = User::query()->whereIn('id', $ids)->get();
        if ($users->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'participant_ids' => ['One or more participants do not exist.'],
            ]);
        }

        return DB::transaction(function () use ($users, $projectId, $subject) {
            $conversation = Conversation::create([
                'project_id' => $projectId,
                'subject' => $subject,
            ]);
            $conversation->users()->sync($users->pluck('id'));

            return $conversation->load('users');
        });
    }

    public function post(Conversation $conversation, User $sender, string $body): Message
    {
        $message = $conversation->messages()->create([
            'sender_user_id' => $sender->id,
            'body' => $body,
        ]);

        $conversation->users()->updateExistingPivot($sender->id, [
            'last_read_at' => now(),
        ]);

        NotifyConversationParticipants::dispatch($message->id);

        return $message->load('sender');
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        $conversation->users()->updateExistingPivot($user->id, [
            'last_read_at' => now(),
        ]);
    }
}
