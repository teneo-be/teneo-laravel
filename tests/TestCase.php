<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use Orchestra\Testbench\TestCase as Orchestra;
use Teneo\Laravel\Events\MessageBounced;
use Teneo\Laravel\Events\MessageClicked;
use Teneo\Laravel\Events\MessageComplained;
use Teneo\Laravel\Events\MessageDelivered;
use Teneo\Laravel\Events\MessageDropped;
use Teneo\Laravel\Events\MessageExpired;
use Teneo\Laravel\Events\MessageOpened;
use Teneo\Laravel\Events\UnknownEventReceived;
use Teneo\Laravel\Events\WebhookTestReceived;
use Teneo\Laravel\TeneoServiceProvider;

abstract class TestCase extends Orchestra
{
    public const EVENTS = [
        MessageDelivered::class,
        MessageBounced::class,
        MessageExpired::class,
        MessageDropped::class,
        MessageComplained::class,
        MessageOpened::class,
        MessageClicked::class,
        WebhookTestReceived::class,
        UnknownEventReceived::class,
    ];

    public const LOGIN = 'mailclass-orders@tlsrelay.teneo.be';

    public const PASSWORD = 'not-a-real-password';

    /** the key behind the secret is the bytes "0123456789abcdef0123456789abcdef" */
    public const SECRET = 'whsec_MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    protected function getPackageProviders($app): array
    {
        return [TeneoServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('teneo.login', self::LOGIN);
        $app['config']->set('teneo.password', self::PASSWORD);
        $app['config']->set('teneo.webhook.secret', self::SECRET);
        $app['config']->set('mail.mailers.teneo', ['transport' => 'teneo']);
        $app['config']->set('mail.from', ['address' => 'billing@example.com', 'name' => 'Billing']);
        $app['config']->set('cache.default', 'array');
    }

    /**
     * Fakes only the events of this package, so that the events of the framework itself keep running.
     */
    protected function fakeTeneoEvents(): void
    {
        Event::fake(self::EVENTS);
    }

    protected function assertNoTeneoEvents(): void
    {
        foreach (self::EVENTS as $class) {
            Event::assertNotDispatched($class);
        }
    }

    protected function fixture(string $name): string
    {
        return file_get_contents(__DIR__.'/Fixtures/webhook/'.$name.'.json');
    }
}
