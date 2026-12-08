<?php
return [
    'enabled' => env('TELEGRAM_LISTINGS_ENABLED', false),
    'publishing_enabled' => env('TELEGRAM_LISTINGS_PUBLISHING_ENABLED', false),
    'composer_enabled' => env('TELEGRAM_COMPOSER_ENABLED', false),
    'bot_token' => env('TELEGRAM_LISTINGS_BOT_TOKEN'),
    // Pin the numeric supergroup ID; the public username must also match.
    'chat_id' => env('TELEGRAM_LISTINGS_CHAT_ID'),
    'username' => 'bambodia',
];
