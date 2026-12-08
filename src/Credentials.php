<?php

namespace Teneo\Laravel;

use SensitiveParameter;
use Teneo\Laravel\Exceptions\InvalidCredentials;

/**
 * The relay login and its password. The login has the form
 * "mailclass-<name>@tlsrelay.teneo.be"; the name is the mail class used by the submission API.
 */
final class Credentials
{
    public const HOST = 'tlsrelay.teneo.be';

    private function __construct(
        public readonly string $login,
        #[SensitiveParameter] public readonly string $password,
        public readonly string $mailClass,
    ) {}

    /**
     * @throws InvalidCredentials
     */
    public static function make(?string $login, #[SensitiveParameter] ?string $password): self
    {
        if (($problem = self::problem($login, $password)) !== null) {
            throw new InvalidCredentials($problem);
        }

        $login = trim((string) $login);

        return new self($login, (string) $password, (string) self::mailClassOf($login));
    }

    /**
     * Describes in plain words what is wrong with a login and password, or returns null when both are usable.
     */
    public static function problem(?string $login, #[SensitiveParameter] ?string $password): ?string
    {
        $login = trim((string) $login);

        if ($login === '') {
            return 'No relay login is set. Set TENEO_RELAY_LOGIN in your .env file to the login of your relay account, for example mailclass-example@'.self::HOST.'.';
        }

        if (self::mailClassOf($login) === null) {
            return 'The relay login does not have the expected shape. It must look like mailclass-<name>@'.self::HOST.', where <name> has 2 to 64 letters and underscores. Check TENEO_RELAY_LOGIN.';
        }

        if ((string) $password === '') {
            return 'No relay password is set. Set TENEO_RELAY_PASSWORD in your .env file to the password of your relay login.';
        }

        return null;
    }

    public function __debugInfo(): array
    {
        return ['login' => $this->login, 'password' => '***', 'mailClass' => $this->mailClass];
    }

    private static function mailClassOf(string $login): ?string
    {
        return preg_match('/^mailclass-([A-Za-z_]{2,64})@'.preg_quote(self::HOST, '/').'$/i', $login, $matches) === 1 ? $matches[1] : null;
    }
}
