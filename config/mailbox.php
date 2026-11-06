<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Roles that may have the in-portal Gmail mailbox
    |--------------------------------------------------------------------------
    |
    | A Super Admin can switch the mailbox on only for users holding one of
    | these roles (HOD now; add 'dean' here later). The Admin Officer and
    | students can never have it, whatever this list says.
    |
    */

    'eligible_roles' => ['hod'],

    /*
    |--------------------------------------------------------------------------
    | Sending limits per mailbox user
    |--------------------------------------------------------------------------
    |
    | max_recipients: most To+Cc+Bcc addresses on one email (hard stop).
    | confirm_above: more recipients than this need an explicit confirmation.
    | per_hour / per_day: most emails one user may send through the portal.
    | alert_per_hour: sending this many in an hour (or hitting a limit)
    | alerts the Super Admins, with counts only.
    | recipients_per_day: most To+Cc+Bcc addresses one user may reach in a
    | day (kept under Google Workspace's own daily recipient limit).
    | max_pending: most emails one user may have waiting out the Undo
    | window at once.
    |
    */

    'send' => [
        'max_recipients' => 20,
        'confirm_above' => 5,
        'per_hour' => 30,
        'per_day' => 150,
        'alert_per_hour' => 20,
        'recipients_per_day' => 1500,
        'max_pending' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Composing
    |--------------------------------------------------------------------------
    |
    | undo_seconds: how long Send waits, with an Undo button, before the
    | email really goes. autosave_seconds: pause in typing before the draft
    | is saved to Gmail Drafts. Attachment limits are in kilobytes.
    |
    */

    'compose' => [
        'undo_seconds' => 10,
        'autosave_seconds' => 5,
        'max_files' => 5,
        'max_file_kb' => 10240,
        'max_total_kb' => 20480,
        'max_subject' => 200,
        'max_body' => 50000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachment safety
    |--------------------------------------------------------------------------
    |
    | Limits for downloading and sending attachments: the biggest file, the
    | most entries a zip may list and the biggest size a zip may unpack to.
    |
    */

    'attachments' => [
        'max_kb' => 25600,
        'max_archive_entries' => 200,
        'max_unpacked_kb' => 102400,
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry on Gmail rate limits
    |--------------------------------------------------------------------------
    |
    | Reads retry on 429 and rate-limit 403 answers with exponential
    | backoff plus random jitter (milliseconds).
    |
    */

    'throttle' => [
        'actions_per_minute' => 600,
    ],

    'http' => [
        'timeout' => 10,
    ],

    'retry' => [
        'max_attempts' => 4,
        'base_ms' => 500,
        'max_ms' => 8000,
    ],

];
