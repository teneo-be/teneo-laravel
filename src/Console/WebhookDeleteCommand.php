<?php

namespace Teneo\Laravel\Console;

use Teneo\Laravel\Exceptions\ApiKeyMissing;
use Teneo\Laravel\Exceptions\ConsoleException;

final class WebhookDeleteCommand extends WebhookCommand
{
    protected $signature = 'teneo:webhook:delete {id : The endpoint id, for example we_abc123} {--force : Do not ask for confirmation}';

    protected $description = 'Delete a webhook endpoint of your Teneo account';

    public function handle(): int
    {
        $id = $this->argument('id');
        $id = is_string($id) ? $id : '';
        if (preg_match('/^we_[0-9A-Za-z]+$/', $id) !== 1) {
            $this->components->error('A webhook id looks like we_abc123. List them with: php artisan teneo:webhook:list');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Delete the webhook endpoint {$id} and its delivery history?")) {
            $this->line('Nothing was deleted.');

            return self::SUCCESS;
        }

        try {
            $this->client()->delete($id);
        } catch (ConsoleException|ApiKeyMissing $e) {
            return $this->report($e);
        }

        $this->components->info("Deleted {$id}.");

        return self::SUCCESS;
    }
}
