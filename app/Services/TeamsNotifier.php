<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class TeamsNotifier
{
    public function notify(string $channelKey, string $text): void
    {
        $url = config("teams.channels.{$channelKey}");
        if (!$url) return;

        // Incoming Webhook clásico: payload simple
        Http::timeout(8)->post($url, [
            'text' => $text,
        ])->throw();
    }
}
