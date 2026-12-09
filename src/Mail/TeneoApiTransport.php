<?php

namespace Teneo\Laravel\Mail;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Teneo\Laravel\Credentials;
use Throwable;

/**
 * Posts the complete MIME message to the Teneo submission API. The API answers HTTP 200 with a JSON body in
 * every case, so the body decides whether the message was accepted. In MIME mode the API takes no from_email, so the
 * envelope sender goes in "return_path": the sender of the Envelope, which is the Sender or else the From address of
 * the message, as with SMTP. Without it the message would leave with an empty Return-Path.
 */
final class TeneoApiTransport extends AbstractTransport
{
    use EncodesTagsAndMetadata;

    public const ENDPOINT = 'https://'.Credentials::HOST;

    private readonly Credentials $credentials;

    private readonly HttpClientInterface $client;

    public function __construct(
        string $login,
        #[SensitiveParameter] string $password,
        ?HttpClientInterface $client = null,
        private readonly string $endpoint = self::ENDPOINT,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($dispatcher, $logger);

        $this->credentials = Credentials::make($login, $password);
        $this->client = $client ?? HttpClient::create(['timeout' => 30]);
    }

    public function __toString(): string
    {
        return 'teneo+'.rtrim($this->endpoint, '/');
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        return parent::send($this->withTeneoHeaders($message), $envelope);
    }

    protected function doSend(SentMessage $message): void
    {
        try {
            $body = json_encode([
                'username' => $this->credentials->login,
                'password' => $this->credentials->password,
                'message' => [
                    'mailclass' => $this->credentials->mailClass,
                    'envelope_recipients' => array_map(static fn (Address $address) => $address->getEncodedAddress(), $message->getEnvelope()->getRecipients()),
                    'return_path' => $message->getEnvelope()->getSender()->getAddress(),
                    'mime' => $message->toString(),
                ],
            ], JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new TransportException('The message cannot be encoded as JSON for the Teneo API: '.$e->getMessage(), 0, $e);
        }

        $response = $this->client->request('POST', rtrim($this->endpoint, '/').'/api/v1/send.json', [
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body' => $body,
        ]);

        try {
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new HttpTransportException('Could not reach the Teneo API: '.$e->getMessage(), $response, 0, $e);
        }

        // the API answers JSON with a "text/html" content type, so the body is decoded here instead of with toArray()
        $result = json_decode($content, true);

        if (! is_array($result)) {
            throw new HttpTransportException(sprintf('Unable to send an email: the Teneo API did not answer with JSON (code %d): %s', $status, mb_substr(trim(strip_tags($content)), 0, 200)), $response);
        }

        if ($status !== 200 || ! in_array($result['success'] ?? null, [1, '1', true], true)) {
            throw new HttpTransportException(sprintf('Unable to send an email: "%s" (reason "%s", code %d).', $this->text($result['error'] ?? null), $this->text($result['result_reason'] ?? null), $status), $response);
        }

        if (is_string($result['message_id'] ?? null) && $result['message_id'] !== '') {
            $message->setMessageId(trim($result['message_id'], '<>'));
        }
    }

    private function text(mixed $value): string
    {
        return is_string($value) && $value !== '' ? $value : 'unknown';
    }
}
