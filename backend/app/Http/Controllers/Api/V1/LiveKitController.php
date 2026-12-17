<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LiveKitTokenRequest;
use App\Models\Assignment;
use App\Models\Conversation;
use App\Services\LiveKitTokenService;
use Illuminate\Http\JsonResponse;

class LiveKitController extends Controller
{
    public function store(LiveKitTokenRequest $request, LiveKitTokenService $liveKit): JsonResponse
    {
        $assignment = $request->filled('assignment_id')
            ? Assignment::query()->findOrFail($request->integer('assignment_id'))
            : null;
        $conversation = $request->filled('conversation_id')
            ? Conversation::query()->findOrFail($request->integer('conversation_id'))
            : null;

        return response()->json([
            'data' => $liveKit->issue(
                $request->user(),
                $request->string('room')->toString(),
                $assignment,
                $conversation,
            ),
            'message' => null,
        ]);
    }
}
