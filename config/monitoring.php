<?php

/*
|--------------------------------------------------------------------------
| Monitoring and alert thresholds
|--------------------------------------------------------------------------
|
| Every number the monitoring uses lives here. Times are in seconds unless
| the key says otherwise.
*/

return [
    'recipients_fallback' => env('MONITORING_ALERT_EMAIL'),

    'healthcheck_ping_url' => env('HEALTHCHECK_PING_URL'),

    'email' => [
        'critical_cooldown_minutes' => 60,
        'warning_cooldown_minutes' => 1440,
        'summary_time' => '20:00',
    ],

    'retention' => [
        'resolved_days' => 30,
        'event_quiet_hours' => 24,
    ],

    'disk' => ['path' => base_path(), 'warn_percent' => 70, 'critical_percent' => 85],

    'sender_quota' => ['warn_percent' => 80],

    'queue_age' => ['warn_seconds' => 300, 'critical_seconds' => 900],

    'slow_pages' => [
        'sample_rate' => 0.1,
        'window_minutes' => 15,
        'min_samples' => 20,
        'max_samples_per_bucket' => 200,
        'warn_p95_ms' => 1000,
        'critical_p95_ms' => 3000,
    ],

    'error_rate' => ['window_hours' => 3, 'warn_ratio' => 2.0, 'min_errors' => 5],

    'gmail' => [
        'refresh_token_lifetime_days' => env('MONITORING_GMAIL_TOKEN_LIFETIME_DAYS'),
        'warn_days_before_expiry' => 1,
    ],

    'scheduler' => ['late_seconds' => 300, 'missed_seconds' => 900],

    'email_failures' => ['critical_count' => 5, 'window_minutes' => 10],

    /*
     * Unusual mailbox sending uses mailbox.send.alert_per_hour in
     * config/mailbox.php, which also drives the existing Super Admin
     * notification.
     */
    'security' => [
        'failed_logins' => ['count' => 10, 'window_minutes' => 10],
        'rate_limited' => ['count' => 20, 'window_minutes' => 10],
        'forbidden' => ['count' => 10, 'window_minutes' => 10],
    ],

    'browser_reports' => [
        'max_body_bytes' => 8192,
        'per_minute_per_ip' => 20,
        'per_minute_global' => 120,
        'ignored_schemes' => [
            'chrome-extension', 'moz-extension', 'safari-extension', 'safari-web-extension',
            'ms-browser-extension', 'edge-extension', 'webkit-masked-url', 'chrome-untrusted',
        ],
    ],
];
