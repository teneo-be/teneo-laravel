<?php

namespace Teneo\Laravel\Tests;

use Teneo\Laravel\Exceptions\WebhookSecretMissing;
use Teneo\Laravel\Webhook\Signature;

class SignatureVerifierTest extends TestCase
{
    use SignsWebhooks;

    private const OLD_SECRET = 'whsec_b2xkb2xkb2xkb2xkb2xkb2xkb2xkb2xkb2xkb2xkb2s=';

    public function test_a_valid_request_verifies(): void
    {
        $this->assertTrue(Signature::verify(self::SECRET, $this->headers('{"a":1}'), '{"a":1}'));
    }

    public function test_header_names_are_case_insensitive_and_values_may_be_lists(): void
    {
        $headers = $this->headers('{}');
        $headers = array_combine(array_map('strtoupper', array_keys($headers)), array_map(fn ($v) => [$v], $headers));

        $this->assertTrue(Signature::verify(self::SECRET, $headers, '{}'));
    }

    public function test_a_wrong_signature_fails(): void
    {
        $headers = $this->headers('{}', 'whsec_'.base64_encode(str_repeat('x', 32)));

        $this->assertFalse(Signature::verify(self::SECRET, $headers, '{}'));
        $this->assertSame(Signature::FAILURE_SIGNATURE, Signature::failure(self::SECRET, $headers, '{}'));
    }

    public function test_a_changed_body_fails(): void
    {
        $this->assertFalse(Signature::verify(self::SECRET, $this->headers('{}'), '{} '));
    }

    public function test_an_expired_timestamp_fails(): void
    {
        $headers = $this->headers('{}', null, time() - 301);

        $this->assertFalse(Signature::verify(self::SECRET, $headers, '{}'));
        $this->assertSame(Signature::FAILURE_TIMESTAMP, Signature::failure(self::SECRET, $headers, '{}'));
    }

    public function test_a_custom_tolerance_widens_the_window(): void
    {
        $headers = $this->headers('{}', null, time() - 3000);

        $this->assertFalse(Signature::verify(self::SECRET, $headers, '{}'));
        $this->assertTrue(Signature::verify(self::SECRET, $headers, '{}', 3600));
    }

    public function test_a_custom_tolerance_can_narrow_the_window(): void
    {
        $headers = $this->headers('{}', null, time() - 30);

        $this->assertTrue(Signature::verify(self::SECRET, $headers, '{}'));
        $this->assertFalse(Signature::verify(self::SECRET, $headers, '{}', 10));
    }

    public function test_the_tolerance_comes_from_the_config_when_not_given(): void
    {
        $headers = $this->headers('{}', null, time() - 3000);

        config(['teneo.webhook.tolerance' => 3600]);

        $this->assertTrue(Signature::verify(self::SECRET, $headers, '{}'));
    }

    public function test_an_invalid_tolerance_in_the_config_falls_back_to_300_seconds(): void
    {
        config(['teneo.webhook.tolerance' => 'soon']);

        $this->assertSame(300, Signature::configuredTolerance());
    }

    public function test_missing_headers_fail(): void
    {
        foreach (['webhook-id', 'webhook-timestamp', 'webhook-signature'] as $name) {
            $headers = $this->headers('{}');
            unset($headers[$name]);

            $this->assertSame(Signature::FAILURE_HEADERS, Signature::failure(self::SECRET, $headers, '{}'), $name);
        }
    }

    public function test_a_timestamp_that_is_not_a_number_fails(): void
    {
        $headers = $this->headers('{}');
        $headers['webhook-timestamp'] = 'yesterday';

        $this->assertFalse(Signature::verify(self::SECRET, $headers, '{}'));
    }

    public function test_either_secret_of_a_rotation_verifies(): void
    {
        $both = [self::SECRET, self::OLD_SECRET];

        $this->assertTrue(Signature::verify($both, $this->headers('{}'), '{}'));
        $this->assertTrue(Signature::verify($both, $this->headers('{}', self::OLD_SECRET), '{}'));
        $this->assertTrue(Signature::verify([self::OLD_SECRET, self::SECRET], $this->headers('{}'), '{}'));
    }

    public function test_a_header_with_two_signatures_verifies_with_the_new_secret_alone(): void
    {
        $time = time();
        $old = $this->headers('{}', self::OLD_SECRET, $time)['webhook-signature'];
        $headers = $this->headers('{}', null, $time);
        $headers['webhook-signature'] = $old.' '.$headers['webhook-signature'];

        $this->assertTrue(Signature::verify(self::SECRET, $headers, '{}'));
    }

    public function test_a_rotation_with_neither_secret_matching_fails(): void
    {
        $other = 'whsec_'.base64_encode(str_repeat('z', 32));

        $this->assertFalse(Signature::verify([self::SECRET, self::OLD_SECRET], $this->headers('{}', $other), '{}'));
    }

    public function test_a_secret_without_the_prefix_works(): void
    {
        $this->assertTrue(Signature::verify(substr(self::SECRET, 6), $this->headers('{}'), '{}'));
    }

    public function test_an_empty_or_invalid_secret_throws(): void
    {
        $this->expectException(WebhookSecretMissing::class);

        Signature::verify('whsec_not base64 !!', $this->headers('{}'), '{}');
    }

    public function test_an_empty_list_of_secrets_throws(): void
    {
        $this->expectException(WebhookSecretMissing::class);

        Signature::verify([], $this->headers('{}'), '{}');
    }

    public function test_the_middleware_and_the_verifier_agree(): void
    {
        config(['teneo.webhook.tolerance' => 3600]);
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body, null, time() - 3000))->assertNoContent();
    }

    /**
     * @return array<string, string> plain header names, as a standalone caller passes them
     */
    private function headers(string $body, ?string $secret = null, ?int $timestamp = null): array
    {
        $server = $this->signedHeaders($body, $secret, $timestamp);

        return [
            'webhook-id' => $server['HTTP_WEBHOOK_ID'],
            'webhook-timestamp' => $server['HTTP_WEBHOOK_TIMESTAMP'],
            'webhook-signature' => $server['HTTP_WEBHOOK_SIGNATURE'],
        ];
    }
}
