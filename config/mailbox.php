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

];
