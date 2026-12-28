<?php

namespace Hop\Bio\Exceptions;

/**
 * The shortener is up but takes no more requests from this member for now (429). $retryAfter says in how many seconds it
 * will again; null when it did not say.
 */
class ShortlinkBusy extends ShortlinkUnavailable
{
    public function __construct(string $message, public readonly ?int $retryAfter = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 429, $previous);
    }
}
