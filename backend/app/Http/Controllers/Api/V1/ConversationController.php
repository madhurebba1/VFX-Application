<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreConversationRequest;
use App\Http\Requests\Api\V1\StoreMessageRequest;
use App\Http\Resources\Api\V1\ConversationResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ConversationService;
use App\Services\PrivateMediaStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $conversations = Conversation::query()
            ->whereHas('users', fn ($users) => $users->whereKey($request->user()->id))
            ->with('users')
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 50));

        return ConversationResource::collection($conversations)->additional(['message' => null])->response();
    }

    public function store(StoreConversationRequest $request, ConversationService $conversations): JsonResponse
    {
        $conversation = $conversations->open(
            $request->user(),
            $request->input('participant_ids'),
            $request->input('project_id'),
            $request->input('subject'),
        );

        return (new ConversationResource($conversation))
            ->additional(['message' => 'Conversation opened. Messaging uses this HTTP API and is not a realtime socket.'])
            ->response()
            ->setStatusCode(201);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $messages = $conversation->messages()->with('sender')->orderBy('id')->paginate(min($request->integer('per_page', 30), 100));

        return MessageResource::collection($messages)->additional(['message' => null])->response();
    }

    public function storeMessage(StoreMessageRequest $request, Conversation $conversation, ConversationService $conversations): JsonResponse
    {
        $message = $conversations->post(
            $conversation,
            $request->user(),
            $request->string('body')->toString(),
            $request->file('file'),
        );

        return (new MessageResource($message))
            ->additional(['message' => 'Message stored.'])
            ->response()
            ->setStatusCode(201);
    }

    public function markRead(Request $request, Conversation $conversation, ConversationService $conversations): JsonResponse
    {
        $this->authorize('view', $conversation);
        $conversations->markRead($conversation, $request->user());

        return response()->json(['data' => null, 'message' => 'Conversation marked read.']);
    }

    public function downloadAttachment(Request $request, Message $message, PrivateMediaStore $media): StreamedResponse
    {
        $this->authorize('view', $message->conversation);
        abort_if(blank($message->attachment_path), 404);

        return $media->download($message->attachment_disk, $message->attachment_path, $message->attachment_name ?? 'attachment');
    }
}
