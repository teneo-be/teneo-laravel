<?php

namespace Teneo\Laravel\Console;

use Illuminate\Console\Command;
use Teneo\Laravel\Api\Webhooks;
use Teneo\Laravel\Exceptions\ApiKeyMissing;
use Teneo\Laravel\Exceptions\ConsoleException;
use Teneo\Laravel\Exceptions\ConsoleForbidden;
use Teneo\Laravel\Exceptions\ConsoleUnauthorized;
use Teneo\Laravel\Exceptions\ConsoleValidationFailed;

abstract class WebhookCommand extends Command
{
    protected function client(): Webhooks
    {
        return Webhooks::fromConfig();
    }

    /** Prints a console error in plain words and returns the failure exit code. */
    protected function report(ConsoleException|ApiKeyMissing $e): int
    {
        $this->components->error($e->getMessage());

        if ($e instanceof ConsoleUnauthorized) {
            $this->line('Check TENEO_API_KEY. The key may be wrong, expired or revoked.');
        } elseif ($e instanceof ConsoleForbidden) {
            $this->line('The API key has no permission for this. Changing webhooks needs the "webhooks" scope, listing needs "read" or "webhooks".');
        } elseif ($e instanceof ConsoleValidationFailed) {
            foreach ($e->fields as $field => $problems) {
                foreach ($problems as $problem) {
                    $this->line("  {$field}: {$problem}");
                }
            }
        }

        return self::FAILURE;
    }
}
