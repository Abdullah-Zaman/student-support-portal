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
    |
    */

    'send' => [
        'max_recipients' => 20,
        'confirm_above' => 5,
        'per_hour' => 30,
        'per_day' => 150,
        'alert_per_hour' => 20,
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

    'retry' => [
        'max_attempts' => 4,
        'base_ms' => 500,
        'max_ms' => 8000,
    ],

];
