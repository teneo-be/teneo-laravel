<?php

namespace Teneo\Laravel\Check;

use Teneo\Laravel\Credentials;
use Teneo\Laravel\Mail\TeneoSmtpTransport;
use Throwable;

final class SmtpRelayProbe implements RelayProbe
{
    public function __construct(private readonly int $timeout = 10) {}

    public function probe(Credentials $credentials): ProbeResult
    {
        $socket = @stream_socket_client('tcp://'.Credentials::HOST.':'.TeneoSmtpTransport::PORT, $errorCode, $errorMessage, $this->timeout);

        if ($socket === false) {
            return ProbeResult::failed('connect', trim((string) $errorMessage) !== '' ? trim((string) $errorMessage) : 'error '.$errorCode);
        }

        fclose($socket);

        $transport = new TeneoSmtpTransport($credentials->login, $credentials->password);

        try {
            // connects, upgrades to TLS and authenticates; sends no message
            $transport->start();
            $transport->stop();
        } catch (Throwable $e) {
            return ProbeResult::failed(self::stageOf($e->getMessage()), $e->getMessage());
        }

        return ProbeResult::ok();
    }

    /**
     * Tells an authentication failure from any other failure of the SMTP conversation.
     */
    public static function stageOf(string $message): string
    {
        return stripos($message, 'authenticat') !== false ? 'auth' : 'smtp';
    }
}
