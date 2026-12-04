<?php

return [
    'disk' => env('WASABI_DISK', 'wasabi'),
    'url_expiration_minutes' => (int) env('WASABI_URL_EXPIRATION_MINUTES', 240),
];
