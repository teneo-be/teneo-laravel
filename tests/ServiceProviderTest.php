<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Teneo\Laravel\Check\RelayProbe;
use Teneo\Laravel\Check\SmtpRelayProbe;
use Teneo\Laravel\Exceptions\InvalidCredentials;
use Teneo\Laravel\Mail\TeneoApiTransport;
use Teneo\Laravel\Mail\TeneoSmtpTransport;
use Teneo\Laravel\TeneoServiceProvider;
use Teneo\Laravel\Tests\Support\ExampleMailable;

class ServiceProviderTest extends TestCase
{
    public function test_the_smtp_transport_is_the_default(): void
    {
        $this->assertInstanceOf(TeneoSmtpTransport::class, Mail::mailer('teneo')->getSymfonyTransport());
    }

    public function test_via_api_gives_the_api_transport(): void
    {
        config(['mail.mailers.teneo' => ['transport' => 'teneo', 'via' => 'api']]);

        $this->assertInstanceOf(TeneoApiTransport::class, Mail::mailer('teneo')->getSymfonyTransport());
    }

    public function test_an_unknown_via_is_refused(): void
    {
        config(['mail.mailers.teneo' => ['transport' => 'teneo', 'via' => 'carrier-pigeon']]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"smtp" or "api"');

        Mail::mailer('teneo');
    }

    public function test_the_credentials_of_the_mailer_entry_win_over_the_config_file(): void
    {
        config(['mail.mailers.teneo' => ['transport' => 'teneo', 'login' => 'mailclass-other@tlsrelay.teneo.be', 'password' => 'p2']]);

        $transport = Mail::mailer('teneo')->getSymfonyTransport();

        $this->assertSame('mailclass-other@tlsrelay.teneo.be', $transport->getUsername());
        $this->assertSame('p2', $transport->getPassword());
    }

    public function test_the_app_boots_without_credentials_and_fails_only_when_the_mailer_is_used(): void
    {
        config(['teneo.login' => null, 'teneo.password' => null]);

        // the application booted without credentials; only the teneo mailer fails, when it is first used
        try {
            Mail::mailer('teneo');
            $this->fail('An exception was expected.');
        } catch (InvalidCredentials $e) {
            $this->assertStringContainsString('TENEO_RELAY_LOGIN', $e->getMessage());
        }

        config(['teneo.login' => self::LOGIN, 'teneo.password' => null]);
        Mail::forgetMailers();

        $this->expectException(InvalidCredentials::class);
        $this->expectExceptionMessage('TENEO_RELAY_PASSWORD');

        Mail::mailer('teneo');
    }

    public function test_a_mailable_with_tags_and_metadata_goes_through_the_api_with_both_headers(): void
    {
        $captured = null;
        $this->app->instance(HttpClientInterface::class, new MockHttpClient(function ($method, $url, $options) use (&$captured) {
            $captured = json_decode($options['body'], true);

            return new MockResponse(json_encode(['success' => 1, 'message_id' => 'abc.123@tlsrelay.teneo.be']));
        }));
        config(['mail.mailers.teneo' => ['transport' => 'teneo', 'via' => 'api']]);

        Mail::mailer('teneo')->to('anna@example.net')->send(new ExampleMailable);

        $mime = $captured['message']['mime'];
        $this->assertSame('orders', $captured['message']['mailclass']);
        $this->assertSame(['anna@example.net'], $captured['message']['envelope_recipients']);
        $this->assertSame(1, preg_match_all('/^X-Tag: order,shipping\r$/m', $mime));
        $this->assertSame(1, preg_match_all('/^X-Metadata: \{"customer":"c-1042","order":"4821"\}\r$/m', $mime));
    }

    public function test_a_failed_api_answer_surfaces_as_a_transport_exception_from_a_mailable(): void
    {
        $this->app->instance(HttpClientInterface::class, new MockHttpClient(new MockResponse(json_encode(['success' => 0, 'error' => 'Authentication failed', 'result_reason' => 'bad_credentials']))));
        config(['mail.mailers.teneo' => ['transport' => 'teneo', 'via' => 'api']]);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Authentication failed');

        Mail::mailer('teneo')->to('anna@example.net')->send(new ExampleMailable);
    }

    public function test_the_config_is_published_under_one_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(TeneoServiceProvider::class, 'teneo-config');

        $this->assertCount(1, $paths);
        $this->assertFileExists(array_key_first($paths));
    }

    public function test_the_probe_is_bound_to_the_smtp_probe_without_opening_a_connection(): void
    {
        $this->assertInstanceOf(SmtpRelayProbe::class, $this->app->make(RelayProbe::class));
    }

    public function test_config_defaults(): void
    {
        $this->assertTrue(config('teneo.webhook.enabled'));
        $this->assertSame('teneo', config('teneo.webhook.prefix'));
    }
}
