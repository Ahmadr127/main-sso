<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lokasi penyimpanan file signing key OAuth2 (Passport)
    |--------------------------------------------------------------------------
    |
    | Default sama dengan Passport: direktori storage. Dapat diarahkan ke
    | direktori lain (mis. shared storage) melalui environment variable.
    |
    */

    'key_path' => env('SSO_KEY_PATH', storage_path()),

    /*
    | Panjang RSA key default (bit) saat generate/rotate dari dashboard.
    */
    'key_bits' => (int) env('SSO_KEY_BITS', 4096),

    /*
    | Password default untuk user hasil import. Bila kosong, password acak
    | dibuat per user dan tidak pernah ditampilkan/dicatat.
    */
    'import' => [
        'default_password' => env('SSO_IMPORT_PASSWORD'),
    ],

    'sync' => [
        'cursor_overlap_seconds' => (int) env('SSO_SYNC_CURSOR_OVERLAP', 60),
        'pull_default_limit' => 200,
        'pull_max_limit' => 500,
        'rate_limit_per_minute' => (int) env('SSO_SYNC_RATE_LIMIT', 60),
        'idempotency_retention_days' => 30,
        'login_rate_limit_per_minute' => 5,
    ],

];
