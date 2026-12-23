<?php

namespace App\Services;

use App\Jobs\NotifyConversationParticipants;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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

    public function post(Conversation $conversation, User $sender, string $body, ?UploadedFile $file = null, ?PrivateMediaStore $media = null): Message
    {
        $attributes = [
            'sender_user_id' => $sender->id,
            'body' => $body,
        ];

        if ($file !== null) {
            $stored = ($media ?? app(PrivateMediaStore::class))->put($file, 'messages/'.$conversation->id);
            $attributes['attachment_disk'] = $stored->disk;
            $attributes['attachment_path'] = $stored->path;
            $attributes['attachment_name'] = $stored->originalName;
            $attributes['attachment_mime'] = $stored->mime;
            $attributes['attachment_size'] = $stored->size;
        }

        $message = $conversation->messages()->create($attributes);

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
