<?php

return [
    'creation_enabled' => env('SHORT_LINK_CREATION_ENABLED', false),
    'redirect_enabled' => env('SHORT_LINK_REDIRECT_ENABLED', false),
    'external_hosts' => array_values(array_filter(array_map(
        static fn ($host) => strtolower(trim($host)),
        explode(',', (string) env('SHORT_LINK_EXTERNAL_HOSTS', ''))
    ))),
];
