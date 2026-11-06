<?php

namespace App\Support\Mailbox;

use InvalidArgumentException;

/**
 * An outgoing email field was refused: a bad address, or a control
 * character that could inject headers. Nothing was sent.
 */
class InvalidOutgoingMail extends InvalidArgumentException {}
