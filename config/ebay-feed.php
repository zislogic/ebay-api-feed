<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Feed File Storage
    |--------------------------------------------------------------------------
    | Local directory where downloaded feed files are stored.
    | Relative to storage_path().
    */
    'storage_path' => env('EBAY_FEED_STORAGE_PATH', 'ebay/feeds'),

    /*
    |--------------------------------------------------------------------------
    | Task Poll Interval (seconds)
    |--------------------------------------------------------------------------
    | How long to wait between status checks when polling a task inline.
    */
    'poll_interval' => (int) env('EBAY_FEED_POLL_INTERVAL', 30),
];
