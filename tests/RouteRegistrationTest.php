<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Route;

class RouteRegistrationTest extends TestCase
{
    use SignsWebhooks;

    public function test_the_route_is_registered_by_default(): void
    {
        $route = Route::getRoutes()->getByName('teneo.webhook');

        $this->assertNotNull($route);
        $this->assertSame('teneo/webhook', $route->uri());
        $this->assertSame(['POST'], $route->methods());
    }

    public function test_the_route_has_no_session_or_csrf_middleware(): void
    {
        $middleware = Route::getRoutes()->getByName('teneo.webhook')->gatherMiddleware();

        $this->assertNotContains('web', $middleware);
        $this->assertCount(1, $middleware);
    }

    public function test_a_get_request_is_not_allowed(): void
    {
        $this->get('/teneo/webhook')->assertStatus(405);
    }
}
