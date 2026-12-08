<?php

namespace Teneo\Laravel\Console;

use Teneo\Laravel\Exceptions\ApiKeyMissing;
use Teneo\Laravel\Exceptions\ConsoleException;

final class WebhookListCommand extends WebhookCommand
{
    protected $signature = 'teneo:webhook:list';

    protected $description = 'List the webhook endpoints of your Teneo account';

    public function handle(): int
    {
        try {
            $endpoints = $this->client()->list();
        } catch (ConsoleException|ApiKeyMissing $e) {
            return $this->report($e);
        }

        if ($endpoints === []) {
            $this->line('No webhook endpoints. Create one with: php artisan teneo:webhook:setup');

            return self::SUCCESS;
        }

        $this->table(['ID', 'URL', 'State', 'Events', 'Accounts'], array_map(fn (array $e): array => [
            $this->text($e['id'] ?? ''),
            $this->text($e['url'] ?? ''),
            $this->text($e['state'] ?? ''),
            is_array($e['events'] ?? null) ? implode(', ', array_map(strval(...), $e['events'])) : '',
            is_array($e['accounts'] ?? null) ? implode(', ', array_map(strval(...), $e['accounts'])) : 'all',
        ], $endpoints));

        return self::SUCCESS;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
