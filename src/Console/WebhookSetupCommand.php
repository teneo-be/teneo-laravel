<?php

namespace Teneo\Laravel\Console;

use Illuminate\Support\Str;
use Teneo\Laravel\Api\Webhooks;
use Teneo\Laravel\Exceptions\ApiKeyMissing;
use Teneo\Laravel\Exceptions\ConsoleException;

final class WebhookSetupCommand extends WebhookCommand
{
    protected $signature = 'teneo:webhook:setup
        {url? : The https address Teneo posts to. Default: the webhook route of this package}
        {--events=* : Event types such as message.bounced. Default: all}
        {--accounts=* : Relay account names. Default: all accounts}
        {--description= : A label shown in the Teneo console}
        {--dry-run : Show what would happen and change nothing}
        {--replace : When the address already exists, replace its signing secret}
        {--write-env : Write the new secret to TENEO_WEBHOOK_SECRET in your .env file}';

    protected $description = 'Create the Teneo webhook endpoint for this application through the console API';

    public function handle(): int
    {
        $url = $this->argument('url') ?? $this->defaultUrl();
        if (! is_string($url) || $url === '') {
            $this->components->error('There is no webhook route in this application (it is switched off). Pass the address: php artisan teneo:webhook:setup https://your-app.example/path');

            return self::FAILURE;
        }

        if (! str_starts_with(strtolower($url), 'https://')) {
            $this->components->error("Teneo only posts to https addresses, and {$url} is not one. Set APP_URL to an https address, or pass one.");

            return self::FAILURE;
        }

        $events = $this->stringList('events');
        $accounts = $this->stringList('accounts');
        $description = $this->option('description');
        $description = is_string($description) && $description !== '' ? $description : null;

        try {
            $client = $this->client();
            $existing = $this->existing($client, $url);

            if ($existing !== null) {
                return $this->existingEndpoint($client, $existing);
            }

            if ($this->option('dry-run')) {
                $this->components->info("Dry run: would create an endpoint for {$url} with ".($events === [] ? 'all events' : implode(', ', $events)).($accounts === [] ? ' for all relay accounts.' : ' for '.implode(', ', $accounts).'.'));

                return self::SUCCESS;
            }

            $created = $client->create($url, $events, $accounts, $description);
        } catch (ConsoleException|ApiKeyMissing $e) {
            return $this->report($e);
        }

        $id = is_string($created['id'] ?? null) ? $created['id'] : '(unknown)';
        $this->components->info("Created the webhook endpoint {$id} for {$url}.");

        return $this->showSecret($created['secret'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $existing
     */
    private function existingEndpoint(Webhooks $client, array $existing): int
    {
        $id = is_string($existing['id'] ?? null) ? $existing['id'] : '';
        $state = is_string($existing['state'] ?? null) ? $existing['state'] : 'unknown';
        $this->components->warn("An endpoint for this address already exists: {$id} ({$state}).");

        if (! $this->option('replace')) {
            $this->line('Nothing was changed. Use --replace to give it a new signing secret (the old one keeps working for 24 hours).');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->components->info("Dry run: would replace the signing secret of {$id}.");

            return self::SUCCESS;
        }

        try {
            $replaced = $client->replaceSecret($id);
        } catch (ConsoleException $e) {
            return $this->report($e);
        }

        $this->components->info("Replaced the signing secret of {$id}. The old secret keeps signing for 24 hours.");

        return $this->showSecret($replaced['secret'] ?? null);
    }

    private function showSecret(mixed $secret): int
    {
        if (! is_string($secret) || $secret === '') {
            $this->components->warn('The console sent no secret. Replace it with: php artisan teneo:webhook:setup --replace');

            return self::FAILURE;
        }

        if ($this->option('write-env') && $this->writeEnv($secret)) {
            $this->components->info('TENEO_WEBHOOK_SECRET was written to your .env file. Clear the config cache if you use one.');
            $this->line('The secret is shown only this once and was not printed.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('Signing secret, shown only this once:');
        $this->line("  {$secret}");
        $this->newLine();
        $this->line('Put it in your .env file as TENEO_WEBHOOK_SECRET, or run the command again with --write-env.');

        return self::SUCCESS;
    }

    private function writeEnv(string $secret): bool
    {
        $path = $this->laravel->environmentFilePath();
        $env = is_file($path) ? file_get_contents($path) : false;
        if ($env === false) {
            $this->components->warn('There is no .env file to write to.');

            return false;
        }

        $line = 'TENEO_WEBHOOK_SECRET='.$secret;
        $count = 0;
        $new = preg_replace('/^TENEO_WEBHOOK_SECRET=.*$/m', $line, $env, -1, $count);
        if ($new === null) {
            return false;
        }
        if ($count === 0) {
            $new = rtrim($env, "\r\n")."\n".$line."\n";
        }

        return file_put_contents($path, $new) !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function existing(Webhooks $client, string $url): ?array
    {
        $wanted = rtrim(strtolower($url), '/');
        foreach ($client->list() as $endpoint) {
            if (is_string($endpoint['url'] ?? null) && rtrim(strtolower($endpoint['url']), '/') === $wanted) {
                return $endpoint;
            }
        }

        return null;
    }

    private function defaultUrl(): ?string
    {
        if (! app('router')->has('teneo.webhook')) {
            return null;
        }

        // built from APP_URL on purpose: in a console process the request host is not known
        $root = rtrim((string) config('app.url'), '/');

        return $root.'/'.ltrim(route('teneo.webhook', [], false), '/');
    }

    /**
     * @return list<string>
     */
    private function stringList(string $option): array
    {
        $out = [];
        foreach ((array) $this->option($option) as $value) {
            foreach (explode(',', (string) $value) as $part) {
                if (($part = trim($part)) !== '') {
                    $out[] = $option === 'events' ? Str::lower($part) : $part;
                }
            }
        }

        return $out;
    }
}
