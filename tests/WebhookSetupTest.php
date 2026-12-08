<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Teneo\Laravel\Api\Webhooks;
use Teneo\Laravel\Check\ProbeResult;
use Teneo\Laravel\Check\RelayProbe;
use Teneo\Laravel\Credentials;
use Teneo\Laravel\Exceptions\ApiKeyMissing;
use Teneo\Laravel\Exceptions\ConsoleForbidden;
use Teneo\Laravel\Exceptions\ConsoleUnauthorized;
use Teneo\Laravel\Exceptions\ConsoleValidationFailed;

class WebhookSetupTest extends TestCase
{
    private const KEY = 'tk_live_supersecretkey123';

    private const API = 'https://console.teneo.be/api/v4/webhooks';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('teneo.api_key', self::KEY);
        $app['config']->set('app.url', 'https://app.example.com');
    }

    /** @return array<string, mixed> */
    private function endpoint(array $over = []): array
    {
        return $over + ['id' => 'we_abc123', 'url' => 'https://app.example.com/teneo/webhook', 'state' => 'active', 'events' => ['message.delivered'], 'accounts' => null];
    }

    private function error(string $code, string $message, array $extra = []): array
    {
        return ['error' => ['code' => $code, 'message' => $message] + $extra];
    }

    private function posts(): int
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'POST')->count();
    }

    public function test_create_posts_the_package_route_with_all_events_and_prints_the_secret_once(): void
    {
        Http::fake([
            self::API => Http::sequence()
                ->push(['data' => []])
                ->push($this->endpoint() + ['secret' => 'whsec_NEWSECRET'], 201),
        ]);

        $this->artisan('teneo:webhook:setup')
            ->expectsOutputToContain('Created the webhook endpoint we_abc123')
            ->expectsOutputToContain('whsec_NEWSECRET')
            ->expectsOutputToContain('TENEO_WEBHOOK_SECRET')
            ->assertExitCode(0);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::API
            && $r['url'] === 'https://app.example.com/teneo/webhook'
            && $r['events'] === Webhooks::EVENTS
            && $r->hasHeader('Authorization', 'Bearer '.self::KEY)
            && ! isset($r['accounts']));
    }

    public function test_the_create_call_carries_an_idempotency_key(): void
    {
        Http::fake([self::API => Http::sequence()->push(['data' => []])->push($this->endpoint() + ['secret' => 'whsec_X'], 201)]);

        $this->artisan('teneo:webhook:setup')->assertExitCode(0);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->header('Idempotency-Key') !== [] && strlen($r->header('Idempotency-Key')[0]) >= 16);
    }

    public function test_events_accounts_description_and_a_given_url_are_sent(): void
    {
        Http::fake([self::API => Http::sequence()->push(['data' => []])->push($this->endpoint() + ['secret' => 'whsec_X'], 201)]);

        $this->artisan('teneo:webhook:setup', [
            'url' => 'https://other.example.com/hook',
            '--events' => ['message.bounced', 'message.complained'],
            '--accounts' => ['shop'],
            '--description' => 'Mailcoach',
        ])->assertExitCode(0);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r['url'] === 'https://other.example.com/hook'
            && $r['events'] === ['message.bounced', 'message.complained']
            && $r['accounts'] === ['shop']
            && $r['description'] === 'Mailcoach');
    }

    public function test_a_non_https_url_is_refused_before_any_call(): void
    {
        Http::fake();

        $this->artisan('teneo:webhook:setup', ['url' => 'http://app.example.com/teneo/webhook'])
            ->expectsOutputToContain('only posts to https')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_an_http_app_url_is_refused_with_a_hint_about_app_url(): void
    {
        config(['app.url' => 'http://localhost']);
        Http::fake();

        $this->artisan('teneo:webhook:setup')->expectsOutputToContain('APP_URL')->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_an_existing_url_is_reported_and_nothing_changes(): void
    {
        Http::fake([self::API => Http::response(['data' => [$this->endpoint()]])]);

        $this->artisan('teneo:webhook:setup')
            ->expectsOutputToContain('already exists: we_abc123')
            ->expectsOutputToContain('Nothing was changed')
            ->assertExitCode(0);

        $this->assertSame(0, $this->posts());
    }

    public function test_replace_rotates_the_secret_of_the_existing_endpoint(): void
    {
        Http::fake([
            self::API => Http::response(['data' => [$this->endpoint()]]),
            self::API.'/we_abc123/secret' => Http::response($this->endpoint() + ['secret' => 'whsec_ROTATED']),
        ]);

        $this->artisan('teneo:webhook:setup', ['--replace' => true])
            ->expectsOutputToContain('whsec_ROTATED')
            ->assertExitCode(0);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/we_abc123/secret');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API);
    }

    public function test_dry_run_makes_no_post_for_a_new_endpoint(): void
    {
        Http::fake([self::API => Http::response(['data' => []])]);
        $this->artisan('teneo:webhook:setup', ['--dry-run' => true])->expectsOutputToContain('Dry run: would create')->assertExitCode(0);
        $this->assertSame(0, $this->posts());
    }

    public function test_dry_run_with_replace_makes_no_post_for_an_existing_endpoint(): void
    {
        Http::fake([self::API => Http::response(['data' => [$this->endpoint()]])]);
        $this->artisan('teneo:webhook:setup', ['--dry-run' => true, '--replace' => true])->expectsOutputToContain('would replace')->assertExitCode(0);
        $this->assertSame(0, $this->posts());
    }

    public function test_a_401_names_the_key_setting_and_never_prints_the_key(): void
    {
        Http::fake([self::API => Http::response($this->error('unauthorized', 'The access token or API key is missing, expired or no longer valid.'), 401)]);

        $this->artisan('teneo:webhook:setup')
            ->expectsOutputToContain('Check TENEO_API_KEY')
            ->doesntExpectOutputToContain(self::KEY)
            ->assertExitCode(1);
    }

    public function test_a_403_explains_the_scope(): void
    {
        Http::fake([
            self::API => Http::sequence()->push(['data' => []])->push($this->error('forbidden', "This credential does not have the 'webhooks' scope."), 403),
        ]);

        $this->artisan('teneo:webhook:setup')
            ->expectsOutputToContain("does not have the 'webhooks' scope")
            ->expectsOutputToContain('needs the "webhooks" scope')
            ->assertExitCode(1);
    }

    public function test_a_422_prints_the_field_errors(): void
    {
        Http::fake([
            self::API => Http::sequence()->push(['data' => []])->push($this->error('validation_failed', 'The request is not valid.', ['fields' => ['url' => ['This address is not reachable.']]]), 422),
        ]);

        $this->artisan('teneo:webhook:setup')
            ->expectsOutputToContain('The request is not valid.')
            ->expectsOutputToContain('url: This address is not reachable.')
            ->assertExitCode(1);
    }

    public function test_no_api_key_gives_a_clear_message_and_no_call(): void
    {
        config(['teneo.api_key' => null]);
        Http::fake();

        $this->artisan('teneo:webhook:setup')->expectsOutputToContain('TENEO_API_KEY')->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_write_env_writes_the_secret_and_does_not_print_it(): void
    {
        $path = sys_get_temp_dir().'/teneo-env-'.uniqid();
        file_put_contents($path, "APP_NAME=x\nTENEO_WEBHOOK_SECRET=old\n");
        $this->app->useEnvironmentPath(dirname($path));
        $this->app->loadEnvironmentFrom(basename($path));
        Http::fake([self::API => Http::sequence()->push(['data' => []])->push($this->endpoint() + ['secret' => 'whsec_WRITTEN'], 201)]);

        try {
            $this->artisan('teneo:webhook:setup', ['--write-env' => true])
                ->doesntExpectOutputToContain('whsec_WRITTEN')
                ->assertExitCode(0);

            $this->assertSame("APP_NAME=x\nTENEO_WEBHOOK_SECRET=whsec_WRITTEN\n", file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function test_the_env_file_is_left_alone_without_write_env(): void
    {
        $path = sys_get_temp_dir().'/teneo-env-'.uniqid();
        file_put_contents($path, "APP_NAME=x\n");
        $this->app->useEnvironmentPath(dirname($path));
        $this->app->loadEnvironmentFrom(basename($path));
        Http::fake([self::API => Http::sequence()->push(['data' => []])->push($this->endpoint() + ['secret' => 'whsec_Y'], 201)]);

        try {
            $this->artisan('teneo:webhook:setup')->assertExitCode(0);
            $this->assertSame("APP_NAME=x\n", file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function test_neither_the_key_nor_the_secret_is_logged_or_put_in_an_exception(): void
    {
        Log::spy();
        Http::fake([self::API => Http::response($this->error('forbidden', 'No scope.'), 403)]);

        try {
            Webhooks::fromConfig()->create('https://app.example.com/x');
            $this->fail('expected an exception');
        } catch (ConsoleForbidden $e) {
            $this->assertStringNotContainsString(self::KEY, $e->getMessage().$e->getTraceAsString());
        }

        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_the_client_maps_statuses_to_typed_exceptions(): void
    {
        $client = Webhooks::fromConfig();

        Http::fake([self::API => Http::response($this->error('unauthorized', 'nope'), 401)]);
        $this->expectExceptionObject(new ConsoleUnauthorized('nope', 401, 'unauthorized'));
        $client->list();
    }

    public function test_the_client_carries_422_fields_and_a_missing_key_throws(): void
    {
        Http::fake([self::API => Http::response($this->error('validation_failed', 'Bad.', ['fields' => ['events' => ['Choose at least one event.']]]), 422)]);

        try {
            Webhooks::fromConfig()->create('https://app.example.com/x');
            $this->fail('expected an exception');
        } catch (ConsoleValidationFailed $e) {
            $this->assertSame(['events' => ['Choose at least one event.']], $e->fields);
            $this->assertSame('validation_failed', $e->errorCode);
        }

        $this->expectException(ApiKeyMissing::class);
        (new Webhooks(null))->list();
    }

    public function test_the_client_covers_find_update_delete_secret_and_test(): void
    {
        Http::fake([
            self::API.'/we_abc123/secret' => Http::response($this->endpoint() + ['secret' => 'whsec_Z']),
            self::API.'/we_abc123/test' => Http::response(['ok' => true]),
            self::API.'/we_abc123' => Http::response($this->endpoint()),
        ]);
        $client = Webhooks::fromConfig();

        $this->assertSame('we_abc123', $client->find('we_abc123')['id']);
        $client->update('we_abc123', ['state' => 'paused']);
        $client->delete('we_abc123');
        $this->assertSame('whsec_Z', $client->replaceSecret('we_abc123')['secret']);
        $this->assertTrue($client->sendTest('we_abc123')['ok']);

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r['state'] === 'paused');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE');
    }

    public function test_list_prints_a_table_and_delete_confirms_unless_forced(): void
    {
        Http::fake([
            self::API => Http::response(['data' => [$this->endpoint()]]),
            self::API.'/we_abc123' => Http::response(null, 204),
        ]);

        $this->artisan('teneo:webhook:list')->expectsOutputToContain('we_abc123')->assertExitCode(0);

        $this->artisan('teneo:webhook:delete', ['id' => 'we_abc123'])->expectsConfirmation('Delete the webhook endpoint we_abc123 and its delivery history?', 'no')->assertExitCode(0);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');

        $this->artisan('teneo:webhook:delete', ['id' => 'we_abc123', '--force' => true])->expectsOutputToContain('Deleted we_abc123')->assertExitCode(0);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE');

        $this->artisan('teneo:webhook:delete', ['id' => 'nonsense', '--force' => true])->assertExitCode(1);
    }

    public function test_check_validates_the_api_key(): void
    {
        $this->app->bind(RelayProbe::class, fn () => new class implements RelayProbe
        {
            public function probe(Credentials $credentials): ProbeResult
            {
                return ProbeResult::ok();
            }
        });

        Http::fake([self::API => Http::sequence()
            ->push(['data' => []])
            ->push($this->error('forbidden', 'x'), 403)
            ->push($this->error('unauthorized', 'x'), 401),
        ]);
        $this->artisan('teneo:check')->expectsOutputToContain('The API key works')->assertExitCode(0);

        $this->artisan('teneo:check')->expectsOutputToContain('no "read" or "webhooks" scope')->assertExitCode(1);

        $this->artisan('teneo:check')->expectsOutputToContain('refused by the console')->assertExitCode(1);

        config(['teneo.api_key' => null]);
        $this->artisan('teneo:check')->expectsOutputToContain('No API key is set')->assertExitCode(0);
    }
}
