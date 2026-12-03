<?php

namespace Teneo\Laravel\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Teneo\Laravel\Credentials;
use Teneo\Laravel\Exceptions\InvalidCredentials;

class CredentialsTest extends TestCase
{
    public function test_a_valid_login_gives_the_mail_class(): void
    {
        $credentials = Credentials::make('mailclass-order_mail@tlsrelay.teneo.be', 'secret');

        $this->assertSame('mailclass-order_mail@tlsrelay.teneo.be', $credentials->login);
        $this->assertSame('order_mail', $credentials->mailClass);
        $this->assertSame('secret', $credentials->password);
    }

    public function test_the_host_and_the_prefix_are_case_insensitive_and_spaces_are_trimmed(): void
    {
        $credentials = Credentials::make("  MailClass-Orders@TLSRELAY.teneo.be\n", 'secret');

        $this->assertSame('Orders', $credentials->mailClass);
    }

    public function test_the_name_may_have_two_to_sixty_four_characters(): void
    {
        $this->assertSame(str_repeat('a', 64), Credentials::make('mailclass-'.str_repeat('a', 64).'@tlsrelay.teneo.be', 'x')->mailClass);
        $this->assertSame('ab', Credentials::make('mailclass-ab@tlsrelay.teneo.be', 'x')->mailClass);
    }

    #[DataProvider('invalidLogins')]
    public function test_an_invalid_login_is_refused(?string $login): void
    {
        $this->expectException(InvalidCredentials::class);

        Credentials::make($login, 'secret');
    }

    public static function invalidLogins(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'no prefix' => ['orders@tlsrelay.teneo.be'];
        yield 'other host' => ['mailclass-orders@example.com'];
        yield 'subdomain of the host' => ['mailclass-orders@evil.tlsrelay.teneo.be'];
        yield 'one letter' => ['mailclass-a@tlsrelay.teneo.be'];
        yield 'sixty-five letters' => ['mailclass-'.str_repeat('a', 65).'@tlsrelay.teneo.be'];
        yield 'digit in the name' => ['mailclass-orders2@tlsrelay.teneo.be'];
        yield 'dash in the name' => ['mailclass-my-orders@tlsrelay.teneo.be'];
        yield 'trailing text' => ['mailclass-orders@tlsrelay.teneo.be.evil.com'];
    }

    public function test_a_missing_password_is_refused(): void
    {
        $this->expectException(InvalidCredentials::class);
        $this->expectExceptionMessage('TENEO_RELAY_PASSWORD');

        Credentials::make('mailclass-orders@tlsrelay.teneo.be', '');
    }

    public function test_the_messages_name_the_env_keys(): void
    {
        $this->assertStringContainsString('TENEO_RELAY_LOGIN', Credentials::problem(null, 'x'));
        $this->assertStringContainsString('TENEO_RELAY_LOGIN', Credentials::problem('nonsense', 'x'));
        $this->assertNull(Credentials::problem('mailclass-orders@tlsrelay.teneo.be', 'x'));
    }

    public function test_the_password_is_not_in_a_debug_dump(): void
    {
        $dump = print_r(Credentials::make('mailclass-orders@tlsrelay.teneo.be', 'hunter2hunter2'), true);

        $this->assertStringNotContainsString('hunter2hunter2', $dump);
    }
}
