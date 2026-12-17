<?php

return [
    'search_console' => [
        // Server-only JSON service account file. Never store it in public/ or a repository.
        'credentials' => env('SEARCH_CONSOLE_CREDENTIALS'),
        'property' => env('SEARCH_CONSOLE_PROPERTY'),
    ],
];
