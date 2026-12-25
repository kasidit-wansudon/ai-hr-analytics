<?php

return [
    // Where people open the page. Commands make links with it.
    'page_url' => rtrim(env('PAGE_URL', 'http://localhost:3000'), '/'),

    // A check-in after this time is late.
    'late_after' => env('HR_LATE_AFTER', '09:15'),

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
