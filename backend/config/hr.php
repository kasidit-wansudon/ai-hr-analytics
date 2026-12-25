<?php

$lateAfter = env('HR_LATE_AFTER') ?: '09:15';
if (! preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $lateAfter)) {
    throw new InvalidArgumentException("HR_LATE_AFTER must be a time such as 09:15, not \"$lateAfter\".");
}

return [
    // Where people open the page. Commands make links with it.
    'page_url' => rtrim(env('PAGE_URL', 'http://localhost:3000'), '/'),

    // A check-in after this time is late.
    'late_after' => str_pad($lateAfter, 5, '0', STR_PAD_LEFT),

    'ml' => [
        'url' => env('ML_SERVICE_URL', 'http://127.0.0.1:8001'),
        'key' => env('ML_SERVICE_API_KEY'),
        // Less than the 30 seconds after which PHP itself stops, so there is still an answer.
        'timeout' => (int) env('ML_SERVICE_TIMEOUT', 25),
    ],

    'dingtalk' => [
        'webhook_url' => env('DINGTALK_WEBHOOK_URL'),
        'secret' => env('DINGTALK_SECRET'),
    ],
];
