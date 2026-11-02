<?php

namespace App\Support\Gmail;

use RuntimeException;

/**
 * Thrown instead of sending when the mail safety guard forbids it.
 */
class GmailSendBlocked extends RuntimeException {}
