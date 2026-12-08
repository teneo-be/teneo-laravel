<?php

namespace Teneo\Laravel;

use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Teneo\Laravel\Check\RelayProbe;
use Teneo\Laravel\Check\SmtpRelayProbe;
use Teneo\Laravel\Console\CheckCommand;
use Teneo\Laravel\Console\WebhookDeleteCommand;
use Teneo\Laravel\Console\WebhookListCommand;
use Teneo\Laravel\Console\WebhookSetupCommand;
use Teneo\Laravel\Mail\TeneoApiTransport;
use Teneo\Laravel\Mail\TeneoSmtpTransport;
use Teneo\Laravel\Webhook\VerifySignature;

class TeneoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/teneo.php', 'teneo');

        $this->app->bind(RelayProbe::class, SmtpRelayProbe::class);
    }

    public function boot(): void
    {
        // the transport is built when the "teneo" mailer is first used, so an unconfigured install does not fail earlier
        $this->callAfterResolving('mail.manager', function (MailManager $manager): void {
            $manager->extend('teneo', fn (array $config) => $this->createTransport($config));
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/teneo.php' => config_path('teneo.php')], 'teneo-config');
            $this->commands([CheckCommand::class, WebhookSetupCommand::class, WebhookListCommand::class, WebhookDeleteCommand::class]);
        }

        $this->registerWebhookRoute();
    }

    /**
     * @param  array<string, mixed>  $config  the entry of the mailer in config/mail.php
     */
    protected function createTransport(array $config): TransportInterface
    {
        $credentials = Credentials::make(
            $config['login'] ?? config('teneo.login'),
            $config['password'] ?? config('teneo.password'),
        );

        return match ($config['via'] ?? 'smtp') {
            'smtp' => new TeneoSmtpTransport($credentials->login, $credentials->password),
            'api' => new TeneoApiTransport(
                $credentials->login,
                $credentials->password,
                $this->app->bound(HttpClientInterface::class) ? $this->app->make(HttpClientInterface::class) : null,
            ),
            default => throw new InvalidArgumentException('The "via" option of the teneo mailer must be "smtp" or "api".'),
        };
    }

    protected function registerWebhookRoute(): void
    {
        if (! config('teneo.webhook.enabled', true) || $this->app->routesAreCached()) {
            return;
        }

        // no "web" middleware group: no session and no CSRF check, the signature is the authentication
        Route::middleware(VerifySignature::class)
            ->prefix(trim((string) config('teneo.webhook.prefix', 'teneo'), '/'))
            ->group(__DIR__.'/../routes/webhook.php');
    }
}
