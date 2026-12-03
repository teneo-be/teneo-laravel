<?php

namespace Teneo\Laravel\Mail;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\RawMessage;
use Teneo\Laravel\Credentials;

/**
 * SMTP to the Teneo relay: port 587, STARTTLS required, AUTH with the relay login and password.
 */
final class TeneoSmtpTransport extends EsmtpTransport
{
    use EncodesTagsAndMetadata;

    public const PORT = 587;

    public function __construct(string $username, #[SensitiveParameter] string $password, ?EventDispatcherInterface $dispatcher = null, ?LoggerInterface $logger = null)
    {
        parent::__construct(Credentials::HOST, self::PORT, false, $dispatcher, $logger);

        $this->setRequireTls(true);
        $this->setUsername($username);
        $this->setPassword($password);
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        return parent::send($this->withTeneoHeaders($message), $envelope);
    }

    protected function parseMessageId(string $mtaResult): string
    {
        // keep the Message-ID header as the message id, since the relay reports that header in its webhooks
        return '';
    }
}
