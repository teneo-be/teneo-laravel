<?php

namespace Teneo\Laravel\Console;

use Illuminate\Console\Command;
use Teneo\Laravel\Check\RelayProbe;
use Teneo\Laravel\Credentials;
use Teneo\Laravel\Exceptions\WebhookSecretMissing;
use Teneo\Laravel\Webhook\VerifySignature;

final class CheckCommand extends Command
{
    protected $signature = 'teneo:check';

    protected $description = 'Check the Teneo relay login without sending any mail';

    public function handle(RelayProbe $probe): int
    {
        $login = config('teneo.login');
        $password = config('teneo.password');

        $this->line('Relay login: '.(is_string($login) && $login !== '' ? $login : '(not set)'));

        if (($problem = Credentials::problem($login, $password)) !== null) {
            $this->components->error($problem);

            return self::FAILURE;
        }

        $this->components->info('The login and password are set and the login has the right shape.');

        $result = $probe->probe(Credentials::make($login, $password));

        if (! $result->ok) {
            $this->components->error(match ($result->stage) {
                'connect' => 'Cannot reach '.Credentials::HOST.' on port 587 ('.$result->detail.'). Your host or firewall may block outgoing port 587.',
                'auth' => 'The relay answered, but refused the login or the password. Check TENEO_RELAY_LOGIN and TENEO_RELAY_PASSWORD.',
                default => 'The relay answered, but the SMTP conversation failed: '.$result->detail,
            });

            return self::FAILURE;
        }

        $this->components->info('Port 587 answers, the connection was upgraded with STARTTLS and the login was accepted.');

        $status = self::SUCCESS;

        try {
            VerifySignature::decodeSecret(config('teneo.webhook.secret'));
            $this->components->info('The webhook secret is set.');
        } catch (WebhookSecretMissing $e) {
            if (config('teneo.webhook.secret') === null || trim((string) config('teneo.webhook.secret')) === '') {
                $this->components->warn('No webhook secret is set. This is fine when you do not receive webhook events.');
            } else {
                $this->components->error($e->getMessage());
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
