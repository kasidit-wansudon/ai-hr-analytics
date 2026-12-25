<?php

return [
    // Addresses of the proxies in front of the API, separated by commas, or * for
    // every sender. Only they may say from which address a request came.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
