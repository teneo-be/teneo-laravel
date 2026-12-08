<?php

namespace Teneo\Laravel\Exceptions;

use RuntimeException;

class ApiKeyMissing extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No Teneo API key is set. Create one in the Teneo console (scope "webhooks") and put it in TENEO_API_KEY.');
    }
}
