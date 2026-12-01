<?php

return [
    'notifications-server' => [
        'host' => env('RESOURCES_NOTIFICATIONS_EXTERNAL_HOST', ''),
        'token' => env('INTERNAL_GATEWAY_TOKEN'),
        // Seconds. Every write endpoint only queues a job on the notifications service, so 5 s is plenty.
        'connect_timeout' => env('RESOURCES_NOTIFICATIONS_CONNECT_TIMEOUT', 2),
        'timeout' => env('RESOURCES_NOTIFICATIONS_TIMEOUT', 5),
    ],
];
