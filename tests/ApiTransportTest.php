<?php

namespace Teneo\Laravel\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Teneo\Laravel\Exceptions\InvalidCredentials;
use Teneo\Laravel\Mail\TeneoApiTransport;

class ApiTransportTest extends TestCase
{
    private const LOGIN = 'mailclass-orders@tlsrelay.teneo.be';

    private ?array $requests = null;

    public function test_the_message_is_posted_as_raw_mime_with_the_credentials_in_the_body(): void
    {
        $transport = $this->transport($this->ok());

        $email = (new Email)
            ->from(new Address('billing@example.com', 'Billing'))
            ->to('anna@example.net')
            ->cc('bob@example.net')
            ->replyTo('support@example.com')
            ->subject('Your order')
            ->text('Hello')
            ->html('<p>Hello</p>');
        $email->getHeaders()->addTextHeader('X-Order-Id', '4821');

        $sent = $transport->send($email);

        $request = $this->requests[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://tlsrelay.teneo.be/api/v1/send.json', $request['url']);
        $this->assertContains('Content-Type: application/json', $request['headers']);

        $body = $request['body'];
        $this->assertSame(['username', 'password', 'message'], array_keys($body));
        $this->assertSame(self::LOGIN, $body['username']);
        $this->assertSame('PASSWORD', $body['password']);
        $this->assertSame(['mailclass', 'envelope_recipients', 'return_path', 'mime'], array_keys($body['message']));
        $this->assertSame('orders', $body['message']['mailclass']);
        $this->assertSame(['anna@example.net', 'bob@example.net'], $body['message']['envelope_recipients']);
        $this->assertSame('billing@example.com', $body['message']['return_path']);
        $this->assertSame($sent->toString(), $body['message']['mime']);

        foreach (['From: Billing <billing@example.com>', 'To: anna@example.net', 'Cc: bob@example.net', 'Reply-To: support@example.com', 'Subject: Your order', 'X-Order-Id: 4821', 'multipart/alternative'] as $part) {
            $this->assertStringContainsString($part, $body['message']['mime']);
        }
    }

    public function test_the_return_path_is_the_bare_from_address_when_there_is_no_sender(): void
    {
        $this->transport($this->ok())->send((new Email)->from(new Address('billing@example.com', 'Billing, Inc.'))->to('anna@example.net')->subject('Hi')->text('Hello'));

        $this->assertSame('billing@example.com', $this->requests[0]['body']['message']['return_path']);
    }

    public function test_the_return_path_is_the_sender_header_when_there_is_one(): void
    {
        $this->transport($this->ok())->send((new Email)->from('billing@example.com')->sender(new Address('system@example.com', 'System'))->to('anna@example.net')->subject('Hi')->text('Hello'));

        $this->assertSame('system@example.com', $this->requests[0]['body']['message']['return_path']);
    }

    public function test_an_explicit_envelope_sender_is_the_return_path(): void
    {
        $this->transport($this->ok())->send(
            (new Email)->from('billing@example.com')->sender('system@example.com')->to('anna@example.net')->subject('Hi')->text('Hello'),
            new Envelope(new Address('bounces@example.com'), [new Address('anna@example.net')]),
        );

        $this->assertSame('bounces@example.com', $this->requests[0]['body']['message']['return_path']);
    }

    public function test_bcc_recipients_are_in_the_envelope_but_not_in_the_headers(): void
    {
        $transport = $this->transport($this->ok());

        $transport->send((new Email)->from('billing@example.com')->to('anna@example.net')->cc('bob@example.net')->bcc('hidden@example.net')->subject('Your order')->text('Hello'));

        $message = $this->requests[0]['body']['message'];
        $this->assertSame(['anna@example.net', 'bob@example.net', 'hidden@example.net'], $message['envelope_recipients']);
        $this->assertStringNotContainsString('hidden@example.net', $message['mime']);
        $this->assertStringNotContainsString('Bcc:', $message['mime']);
    }

    public function test_the_envelope_decides_who_receives_the_message(): void
    {
        $transport = $this->transport($this->ok());

        $transport->send(
            (new Email)->from('billing@example.com')->to('anna@example.net')->subject('Your order')->text('Hello'),
            new Envelope(new Address('bounces@example.com'), [new Address('redirect@example.org'), new Address('copy@example.org')]),
        );

        $this->assertSame(['redirect@example.org', 'copy@example.org'], $this->requests[0]['body']['message']['envelope_recipients']);
    }

    public function test_the_message_id_of_the_answer_is_the_id_of_the_sent_message(): void
    {
        $sent = $this->transport($this->ok('1795539476305.1A2B3C@tlsrelay.teneo.be'))->send($this->email());

        $this->assertSame('1795539476305.1A2B3C@tlsrelay.teneo.be', $sent->getMessageId());
    }

    public function test_tags_and_metadata_are_sent_as_one_header_each(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new TagHeader('order'));
        $email->getHeaders()->add(new TagHeader('shipping'));
        $email->getHeaders()->add(new MetadataHeader('customer', 'c-1042'));

        $this->transport($this->ok())->send($email);

        $mime = $this->requests[0]['body']['message']['mime'];
        $this->assertSame(1, preg_match_all('/^X-Tag: order,shipping\r$/m', $mime));
        $this->assertSame(1, preg_match_all('/^X-Metadata: \{"customer":"c-1042"\}\r$/m', $mime));
    }

    public function test_the_metadata_limit_applies_to_the_api_as_well(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new MetadataHeader('k', str_repeat('a', 986)));

        $this->expectException(TransportException::class);

        $this->transport($this->ok())->send($email);
    }

    public function test_success_zero_is_an_error_with_the_error_and_the_reason(): void
    {
        $transport = $this->transport(new MockResponse(json_encode(['success' => 0, 'error' => 'Authentication failed', 'result_reason' => 'bad_credentials']), ['response_headers' => ['Content-Type: text/html']]));

        $this->expectException(HttpTransportException::class);
        $this->expectExceptionMessage('Authentication failed');

        $transport->send($this->email());
    }

    public function test_the_reason_is_in_the_message_too(): void
    {
        $transport = $this->transport(new MockResponse(json_encode(['success' => 0, 'error' => 'No recipients', 'result_reason' => 'no_valid_recipients'])));

        try {
            $transport->send($this->email());
            $this->fail('An exception was expected.');
        } catch (HttpTransportException $e) {
            $this->assertStringContainsString('No recipients', $e->getMessage());
            $this->assertStringContainsString('no_valid_recipients', $e->getMessage());
            $this->assertStringNotContainsString('PASSWORD', $e->getMessage());
        }
    }

    public function test_a_body_that_is_not_json_is_an_error(): void
    {
        $transport = $this->transport(new MockResponse('<html><body>Bad gateway</body></html>', ['http_code' => 200]));

        $this->expectException(HttpTransportException::class);
        $this->expectExceptionMessage('did not answer with JSON');

        $transport->send($this->email());
    }

    public function test_a_status_other_than_200_is_an_error_even_with_success_one(): void
    {
        $transport = $this->transport(new MockResponse(json_encode(['success' => 1, 'message_id' => 'x']), ['http_code' => 502]));

        $this->expectException(HttpTransportException::class);
        $this->expectExceptionMessage('code 502');

        $transport->send($this->email());
    }

    public function test_a_non_200_status_with_a_non_json_body_is_an_error(): void
    {
        $transport = $this->transport(new MockResponse('Service unavailable', ['http_code' => 503]));

        $this->expectException(HttpTransportException::class);

        $transport->send($this->email());
    }

    public function test_a_timeout_is_a_transport_exception(): void
    {
        $transport = $this->transport(new MockResponse('', ['error' => 'Idle timeout reached for "https://tlsrelay.teneo.be/api/v1/send.json".']));

        $this->expectException(HttpTransportException::class);
        $this->expectExceptionMessage('Could not reach the Teneo API');

        $transport->send($this->email());
    }

    public function test_an_invalid_login_is_refused_when_the_transport_is_created(): void
    {
        $this->expectException(InvalidCredentials::class);

        new TeneoApiTransport('someone@example.com', 'PASSWORD');
    }

    public function test_to_string_names_the_endpoint_without_credentials(): void
    {
        $this->assertSame('teneo+https://tlsrelay.teneo.be', (string) $this->transport($this->ok()));
    }

    private function email(): Email
    {
        return (new Email)->from('billing@example.com')->to('anna@example.net')->subject('Your order')->text('Hello');
    }

    private function ok(string $messageId = '1795539476305.AB12@tlsrelay.teneo.be'): MockResponse
    {
        return new MockResponse(json_encode(['success' => 1, 'message_id' => $messageId]), ['response_headers' => ['Content-Type: text/html; charset=UTF-8']]);
    }

    private function transport(MockResponse $response): TeneoApiTransport
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $options['headers'],
                'body' => json_decode($options['body'], true),
            ];

            return $response;
        });

        return new TeneoApiTransport(self::LOGIN, 'PASSWORD', $client);
    }
}
