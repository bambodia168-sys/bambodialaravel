<?php

return [
    // Independent opt-in; enabling this does not enable checkout or live payments.
    'enabled' => env('HONGGUA_TRIAL_ENABLED', false),
    'product_id' => '210372609',
    'sign_secret' => env('HONGGUA_TRIAL_SIGN_SECRET'),
    'device_pepper' => env('HONGGUA_TRIAL_DEVICE_PEPPER'),
];
