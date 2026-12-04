<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Demo catalog visibility
    |--------------------------------------------------------------------------
    |
    | Enabled by default outside production so preview environments can show
    | seeded sample products. Production hides demo records unless explicitly
    | opted in with CATALOG_SHOW_DEMO_PRODUCTS=true.
    |
    */
    'show_demo_products' => (bool) env(
        'CATALOG_SHOW_DEMO_PRODUCTS',
        env('APP_ENV', 'production') !== 'production'
    ),
];
