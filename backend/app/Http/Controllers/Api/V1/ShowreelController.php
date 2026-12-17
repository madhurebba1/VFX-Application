<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PlaybackRequest;
use App\Services\BunnyStreamService;
use Illuminate\Http\JsonResponse;

class ShowreelController extends Controller
{
    public function playback(PlaybackRequest $request, BunnyStreamService $bunny): JsonResponse
    {
        return response()->json([
            'data' => $bunny->authorizePlayback($request->user(), $request->string('video_id')->toString()),
            'message' => null,
        ]);
    }
}
