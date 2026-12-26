<?php

namespace App\Services;

use RuntimeException;

/** Meta answered a call with an error; keeps the details that explain it. */
class MetaApiException extends RuntimeException
{
    /** Error subcode (with code 10): "You are temporarily restricted from sending messages." */
    public const RESTRICTED = 1893063;

    /** @param array<string, mixed> $details code, subcode, type, user_message, trace, http */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public function isRestriction(): bool
    {
        return (int) ($this->details['subcode'] ?? 0) === self::RESTRICTED;
    }
}
