<?php

namespace Teneo\Laravel\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;
use Symfony\Component\Mime\Email;
use Teneo\Laravel\Mail\TeneoSmtpTransport;

class SmtpTransportTest extends TestCase
{
    public function test_the_transport_talks_to_the_relay_over_starttls_on_port_587(): void
    {
        $transport = new TeneoSmtpTransport('mailclass-orders@tlsrelay.teneo.be', 'PASSWORD');

        $this->assertSame('smtp://tlsrelay.teneo.be:587', (string) $transport);
        $this->assertTrue($transport->isTlsRequired());
        $this->assertSame('mailclass-orders@tlsrelay.teneo.be', $transport->getUsername());
        $this->assertSame('PASSWORD', $transport->getPassword());
    }

    public function test_the_message_id_is_the_message_id_header_without_angle_brackets(): void
    {
        $sent = $this->transport()->send($this->email());

        $this->assertSame(1, preg_match('/^Message-ID: <([^>]++)>\r$/m', $sent->toString(), $matches));
        $this->assertSame($matches[1], $sent->getMessageId());
    }

    public function test_one_tag_is_sent_as_the_tag_header(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new TagHeader('order'));

        $this->assertSame(1, preg_match_all('/^X-Tag: order\r$/m', $this->transport()->send($email)->toString()));
    }

    public function test_several_tags_are_sent_as_one_header_joined_by_a_comma(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new TagHeader('order'));
        $email->getHeaders()->add(new TagHeader('shipping'));

        $mime = $this->transport()->send($email)->toString();

        $this->assertSame(1, preg_match_all('/^X-Tag: /m', $mime));
        $this->assertSame(1, preg_match('/^X-Tag: order,shipping\r$/m', $mime));
    }

    public function test_a_tag_with_a_comma_is_refused(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new TagHeader('a,b'));

        $this->expectException(TransportException::class);

        $this->transport()->send($email);
    }

    public function test_metadata_is_sent_as_one_json_object(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new MetadataHeader('customer', 'c-1042'));
        $email->getHeaders()->add(new MetadataHeader('order', '4821'));

        $mime = $this->transport()->send($email)->toString();

        $this->assertSame(1, preg_match_all('/^X-Metadata: /m', $mime));
        $this->assertStringContainsString('X-Metadata: {"customer":"c-1042","order":"4821"}', $mime);
        $this->assertStringNotContainsString('X-Metadata-customer', $mime);
    }

    public function test_metadata_of_exactly_986_bytes_is_accepted_and_one_more_byte_is_refused(): void
    {
        // {"k":"<value>"} is 8 bytes plus the value
        $email = $this->email();
        $email->getHeaders()->add(new MetadataHeader('k', str_repeat('a', 986 - 8)));
        $mime = $this->transport()->send($email)->toString();
        $this->assertSame(1, preg_match('/^X-Metadata: (\{.+\})\r$/m', $mime, $matches));
        $this->assertSame(986, strlen($matches[1]));

        $email = $this->email();
        $email->getHeaders()->add(new MetadataHeader('k', str_repeat('a', 986 - 8 + 1)));

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('987 bytes');

        $this->transport()->send($email);
    }

    public function test_the_message_of_the_application_is_not_changed(): void
    {
        $email = $this->email();
        $email->getHeaders()->add(new TagHeader('order'));
        $before = $email->getHeaders()->toString();

        $this->transport()->send($email);

        $this->assertSame($before, $email->getHeaders()->toString());
    }

    public function test_an_own_tag_header_is_left_alone_when_no_tag_was_set(): void
    {
        $email = $this->email();
        $email->getHeaders()->addTextHeader('X-Tag', 'by-hand');
        $email->getHeaders()->addTextHeader('X-Metadata', '{"a":"b"}');

        $mime = $this->transport()->send($email)->toString();

        $this->assertStringContainsString("X-Tag: by-hand\r\n", $mime);
        $this->assertStringContainsString('X-Metadata: {"a":"b"}', $mime);
    }

    private function email(): Email
    {
        return (new Email)->from('billing@example.com')->to('anna@example.net')->subject('Your order')->text('Hello');
    }

    /**
     * A transport with a fake stream, so that no connection is opened.
     */
    private function transport(): TeneoSmtpTransport
    {
        $stream = new class extends AbstractStream
        {
            private string $reply;

            public function initialize(): void
            {
                $this->reply = '220 relay ESMTP';
            }

            public function write(string $bytes, bool $debug = true): void
            {
                $this->reply = match (true) {
                    str_starts_with($bytes, 'DATA') => '354 Go ahead',
                    $bytes === "\r\n.\r\n" => '250 OK queued as 1A2B3C4D',
                    default => '250 OK',
                };
            }

            public function readLine(): string
            {
                return $this->reply."\r\n";
            }

            public function flush(): void {}

            public function isTLS(): bool
            {
                return true;
            }

            protected function getReadConnectionDescription(): string
            {
                return 'fake';
            }
        };
        $transport = new TeneoSmtpTransport('mailclass-orders@tlsrelay.teneo.be', 'PASSWORD');
        (new \ReflectionProperty(SmtpTransport::class, 'stream'))->setValue($transport, $stream);

        return $transport;
    }
}
