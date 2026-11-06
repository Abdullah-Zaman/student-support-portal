<?php

namespace App\Support\Gmail;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * A failed Gmail or Google call. Its message holds only the status code,
 * never any of Google's response text, so nothing from a mailbox can end
 * up in the logs.
 */
class GmailRequestException extends RequestException
{
    /**
     * Returns the response, or throws when the call failed.
     *
     * @throws GmailRequestException
     */
    public static function throwIfFailed(Response $response): Response
    {
        if ($response->failed()) {
            throw new self($response);
        }

        return $response;
    }

    protected function prepareMessage(Response $response): string
    {
        return 'Google request failed with status code '.$response->status();
    }
}
