<?php

namespace App\Support\Gmail;

use RuntimeException;

/**
 * The portal refused to send: too many recipients or a sending limit
 * was reached. Nothing was sent.
 */
class MailboxSendBlocked extends RuntimeException {}
