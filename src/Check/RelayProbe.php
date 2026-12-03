<?php

namespace Teneo\Laravel\Check;

use Teneo\Laravel\Credentials;

/**
 * The network part of "php artisan teneo:check". It sends no mail. Bind another implementation to test without a network.
 */
interface RelayProbe
{
    public function probe(Credentials $credentials): ProbeResult;
}
