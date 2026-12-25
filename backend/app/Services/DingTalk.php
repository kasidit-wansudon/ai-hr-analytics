<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Posts to a DingTalk group robot, if one is configured.
 */
class DingTalk
{
    public function send(string $title, string $text): bool
    {
        $url = config('hr.dingtalk.webhook_url');
        if (! $url) {
            return false;
        }
        if ($secret = config('hr.dingtalk.secret')) {
            $timestamp = (string) now()->getTimestampMs();
            $sign = base64_encode(hash_hmac('sha256', "$timestamp\n$secret", $secret, true));
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query(['timestamp' => $timestamp, 'sign' => $sign]);
        }
        try {
            $response = Http::timeout(10)
                ->post($url, ['msgtype' => 'markdown', 'markdown' => ['title' => $title, 'text' => $text]]);
        } catch (ConnectionException) { // its message contains the address with the access token
            Log::error('DingTalk cannot be reached');

            return false;
        }
        if ($response->failed() || $response->json('errcode') !== 0) {
            Log::error('DingTalk refused the message', ['status' => $response->status(), 'code' => $response->json('errcode')]);

            return false;
        }

        return true;
    }
}
