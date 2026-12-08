<?php

namespace Teneo\Laravel\Exceptions;

use RuntimeException;

/**
 * The Teneo console API refused a request or could not be reached. The message is the one the API sent. It never
 * contains the API key.
 */
class ConsoleException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $fields  field errors of a 422 answer
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly array $fields = [],
    ) {
        parent::__construct($message, $status);
    }
}
