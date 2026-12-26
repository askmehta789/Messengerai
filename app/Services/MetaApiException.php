<?php

namespace App\Services;

use RuntimeException;

/** Meta answered a call with an error; keeps the details that explain it. */
class MetaApiException extends RuntimeException
{
    /** @param array<string, mixed> $details code, subcode, type, user_message, trace, http */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
