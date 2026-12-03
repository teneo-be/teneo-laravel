<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Route;

class RouteCustomPrefixTest extends TestCase
{
    use SignsWebhooks;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('teneo.webhook.prefix', '/hooks/mail/');
    }

    public function test_the_prefix_is_used(): void
    {
        $this->assertSame('hooks/mail/webhook', Route::getRoutes()->getByName('teneo.webhook')->uri());

        $body = $this->fixture('delivered');
        $this->postRaw($body, $this->signedHeaders($body), '/hooks/mail/webhook')->assertNoContent();
        $this->postRaw($body, $this->signedHeaders($body), '/teneo/webhook')->assertNotFound();
    }
}
