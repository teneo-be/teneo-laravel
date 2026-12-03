<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Route;

class RouteSwitchedOffTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('teneo.webhook.enabled', false);
    }

    public function test_no_route_is_registered(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('teneo.webhook'));
        $this->post('/teneo/webhook')->assertNotFound();
    }
}
