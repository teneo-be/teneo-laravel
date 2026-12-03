<?php

namespace Teneo\Laravel\Tests;

use Teneo\Laravel\Check\ProbeResult;
use Teneo\Laravel\Check\RelayProbe;
use Teneo\Laravel\Check\SmtpRelayProbe;
use Teneo\Laravel\Credentials;

class CheckCommandTest extends TestCase
{
    public function test_a_good_login_passes_and_the_probe_gets_the_credentials(): void
    {
        $probe = $this->fakeProbe(ProbeResult::ok());

        $this->artisan('teneo:check')
            ->expectsOutputToContain('Port 587 answers')
            ->expectsOutputToContain('The webhook secret is set')
            ->assertExitCode(0);

        $this->assertSame([self::LOGIN.'|'.self::PASSWORD.'|orders'], $probe->seen);
    }

    public function test_a_wrong_password_is_explained(): void
    {
        $this->fakeProbe(ProbeResult::failed('auth', '535 5.7.8 Authentication failed'));

        $this->artisan('teneo:check')
            ->expectsOutputToContain('refused the login or the password')
            ->assertExitCode(1);
    }

    public function test_a_blocked_port_is_explained(): void
    {
        $this->fakeProbe(ProbeResult::failed('connect', 'Connection timed out'));

        $this->artisan('teneo:check')
            ->expectsOutputToContain('Cannot reach tlsrelay.teneo.be on port 587')
            ->assertExitCode(1);
    }

    public function test_another_smtp_failure_shows_the_detail(): void
    {
        $this->fakeProbe(ProbeResult::failed('smtp', 'STARTTLS is not offered'));

        $this->artisan('teneo:check')
            ->expectsOutputToContain('STARTTLS is not offered')
            ->assertExitCode(1);
    }

    public function test_a_bad_login_shape_fails_without_asking_the_network(): void
    {
        config(['teneo.login' => 'someone@example.com']);
        $probe = $this->fakeProbe(ProbeResult::ok());

        $this->artisan('teneo:check')
            ->expectsOutputToContain('does not have the expected shape')
            ->assertExitCode(1);

        $this->assertSame([], $probe->seen);
    }

    public function test_a_missing_password_fails_without_asking_the_network(): void
    {
        config(['teneo.password' => null]);
        $probe = $this->fakeProbe(ProbeResult::ok());

        $this->artisan('teneo:check')
            ->expectsOutputToContain('TENEO_RELAY_PASSWORD')
            ->assertExitCode(1);

        $this->assertSame([], $probe->seen);
    }

    public function test_a_missing_webhook_secret_is_only_a_note(): void
    {
        config(['teneo.webhook.secret' => null]);
        $this->fakeProbe(ProbeResult::ok());

        $this->artisan('teneo:check')
            ->expectsOutputToContain('No webhook secret is set')
            ->assertExitCode(0);
    }

    public function test_a_malformed_webhook_secret_fails(): void
    {
        config(['teneo.webhook.secret' => 'whsec_%%%']);
        $this->fakeProbe(ProbeResult::ok());

        $this->artisan('teneo:check')
            ->expectsOutputToContain('is not valid')
            ->assertExitCode(1);
    }

    public function test_the_password_is_never_printed(): void
    {
        $this->fakeProbe(ProbeResult::failed('auth', 'denied'));

        $this->artisan('teneo:check')
            ->doesntExpectOutputToContain(self::PASSWORD)
            ->assertExitCode(1);
    }

    public function test_the_real_probe_tells_an_authentication_failure_from_other_failures(): void
    {
        $this->assertSame('auth', SmtpRelayProbe::stageOf('Failed to authenticate on SMTP server with username "x" using the following authenticators: "LOGIN".'));
        $this->assertSame('smtp', SmtpRelayProbe::stageOf('Unable to connect with STARTTLS: stream_socket_enable_crypto() failed'));
    }

    private function fakeProbe(ProbeResult $result): object
    {
        $probe = new class($result) implements RelayProbe
        {
            public array $seen = [];

            public function __construct(private ProbeResult $result) {}

            public function probe(Credentials $credentials): ProbeResult
            {
                $this->seen[] = $credentials->login.'|'.$credentials->password.'|'.$credentials->mailClass;

                return $this->result;
            }
        };
        $this->app->instance(RelayProbe::class, $probe);

        return $probe;
    }
}
