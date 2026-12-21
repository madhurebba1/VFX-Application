<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class YoutubeLinkService
{
    public function extractId(string $url): string
    {
        $url = trim($url);
        $patterns = [
            '~(?:youtube\.com/watch\?(?:[^#]*&)?v=|youtube\.com/embed/|youtube\.com/shorts/|youtube\.com/live/|youtu\.be/)([A-Za-z0-9_-]{11})~',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $matches) === 1) {
                return $matches[1];
            }
        }

        throw ValidationException::withMessages([
            'youtube_url' => ['Enter a supported YouTube video URL.'],
        ]);
    }

    /**
     * @return array{video_id: string, channel_id: ?string, title: ?string}
     */
    public function verify(string $videoId): array
    {
        $response = Http::timeout(8)->get('https://www.youtube.com/oembed', [
            'url' => 'https://www.youtube.com/watch?v='.$videoId,
            'format' => 'json',
        ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'youtube_url' => ['This YouTube video is not accessible or cannot be embedded.'],
            ]);
        }

        $authorUrl = (string) $response->json('author_url');
        $channelId = null;
        if (preg_match('~/channel/(UC[A-Za-z0-9_-]+)~', $authorUrl, $matches) === 1) {
            $channelId = $matches[1];
        }

        return [
            'video_id' => $videoId,
            'channel_id' => $channelId,
            'title' => $response->json('title'),
        ];
    }
}
