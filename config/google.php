<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Staff Google sign-in
    |--------------------------------------------------------------------------
    |
    | Comma-separated email domains whose Google accounts may sign in as
    | staff (Admin Officer, HOD, Dean, Super Admin). Students never sign
    | in with Google.
    |
    */

    'staff_domains' => array_values(array_filter(array_map(
        fn (string $domain) => strtolower(trim($domain)),
        explode(',', (string) env('STAFF_GOOGLE_DOMAINS', 'superior.edu.pk')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Staff password login
    |--------------------------------------------------------------------------
    |
    | When false, Admin Officers, HODs and Deans can only sign in with
    | Google. The Super Admin always keeps password login as a fallback.
    | Defaults to true everywhere except production.
    |
    */

    'staff_password_login' => (bool) env('STAFF_PASSWORD_LOGIN', env('APP_ENV') !== 'production'),

    /*
    |--------------------------------------------------------------------------
    | Email mismatch (local testing only)
    |--------------------------------------------------------------------------
    |
    | When true and the app is not in production, a staff member may
    | connect a Google account whose address differs from their portal
    | email (e.g. a personal Gmail for local testing). Always off in
    | production, whatever this is set to.
    |
    */

    'allow_email_mismatch' => (bool) env('GOOGLE_ALLOW_EMAIL_MISMATCH', false),

    /*
    |--------------------------------------------------------------------------
    | Forward email attachments
    |--------------------------------------------------------------------------
    |
    | Most raw bytes of application attachments put in one forward email.
    | Base64 adds about a third and Gmail's limit is 25 MB, so 15 MB keeps
    | a safe margin. Files beyond it are listed by name instead.
    |
    */

    'forward_attachment_limit_bytes' => 15 * 1024 * 1024,

    /*
    |--------------------------------------------------------------------------
    | Importing replies from Gmail
    |--------------------------------------------------------------------------
    |
    | thread_days: a Gmail thread is checked while it had activity within
    | this many days. subject_scan_days: how far back the mailbox is
    | searched for subjects that contain an application number (first run
    | and the manual refresh). recipient_lookup_days: how long the portal
    | keeps looking for a forward in its recipient's mailbox. search_pages:
    | most pages of 100 results read per search.
    |
    */

    'inbox' => [
        'thread_days' => 90,
        'subject_scan_days' => 30,
        'recipient_lookup_days' => 7,
        'search_pages' => 5,
    ],

];
