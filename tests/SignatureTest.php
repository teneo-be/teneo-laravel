<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use Teneo\Laravel\Events\MessageDelivered;

class SignatureTest extends TestCase
{
    use SignsWebhooks;

    public function test_a_valid_signature_is_accepted(): void
    {
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body))->assertNoContent();
    }

    public function test_a_wrong_secret_is_refused(): void
    {
        $body = $this->fixture('delivered');
        $other = 'whsec_'.base64_encode(str_repeat('x', 32));

        $this->postRaw($body, $this->signedHeaders($body, $other))->assertStatus(401);
    }

    public function test_an_old_timestamp_is_refused(): void
    {
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body, null, time() - 301))->assertStatus(401);
    }

    public function test_a_future_timestamp_is_refused(): void
    {
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body, null, time() + 301))->assertStatus(401);
    }

    public function test_a_timestamp_inside_the_tolerance_is_accepted(): void
    {
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body, null, time() - 290))->assertNoContent();
    }

    public function test_missing_headers_are_refused(): void
    {
        $body = $this->fixture('delivered');

        foreach (['HTTP_WEBHOOK_ID', 'HTTP_WEBHOOK_TIMESTAMP', 'HTTP_WEBHOOK_SIGNATURE'] as $header) {
            $server = $this->signedHeaders($body);
            unset($server[$header]);

            $this->postRaw($body, $server)->assertStatus(400);
        }
    }

    public function test_a_timestamp_that_is_not_a_number_is_refused(): void
    {
        $body = $this->fixture('delivered');
        $server = $this->signedHeaders($body);
        $server['HTTP_WEBHOOK_TIMESTAMP'] = 'yesterday';

        $this->postRaw($body, $server)->assertStatus(400);
    }

    public function test_the_second_of_two_signatures_may_match(): void
    {
        $body = $this->fixture('delivered');
        $old = $this->signedHeaders($body, 'whsec_'.base64_encode(str_repeat('o', 32)), $time = time())['HTTP_WEBHOOK_SIGNATURE'];
        $server = $this->signedHeaders($body, null, $time);
        $server['HTTP_WEBHOOK_SIGNATURE'] = $old.' '.$server['HTTP_WEBHOOK_SIGNATURE'];

        $this->postRaw($body, $server)->assertNoContent();

        $server['HTTP_WEBHOOK_SIGNATURE'] = $this->signedHeaders($body, null, $time)['HTTP_WEBHOOK_SIGNATURE'].' '.$old;

        $this->postRaw($body, $server)->assertNoContent();
    }

    public function test_two_wrong_signatures_are_refused(): void
    {
        $body = $this->fixture('delivered');
        $a = $this->signedHeaders($body, 'whsec_'.base64_encode(str_repeat('a', 32)), $time = time())['HTTP_WEBHOOK_SIGNATURE'];
        $b = $this->signedHeaders($body, 'whsec_'.base64_encode(str_repeat('b', 32)), $time)['HTTP_WEBHOOK_SIGNATURE'];
        $server = $this->signedHeaders($body, null, $time);
        $server['HTTP_WEBHOOK_SIGNATURE'] = $a.' '.$b;

        $this->postRaw($body, $server)->assertStatus(401);
    }

    public function test_the_raw_body_is_signed_not_a_reencoded_copy(): void
    {
        $this->fakeTeneoEvents();
        $body = $this->fixture('delivered');
        // the same JSON with other whitespace has another signature
        $reencoded = json_encode(json_decode($body, true));
        $this->assertNotSame($body, $reencoded);

        $this->postRaw($reencoded, $this->signedHeaders($body))->assertStatus(401);
        $this->assertNoTeneoEvents();

        $this->postRaw($reencoded, $this->signedHeaders($reencoded))->assertNoContent();
    }

    public function test_a_body_changed_after_signing_is_refused(): void
    {
        $body = $this->fixture('delivered');
        $server = $this->signedHeaders($body);

        $this->postRaw($body.' ', $server)->assertStatus(401);
    }

    public function test_the_id_is_part_of_the_signature(): void
    {
        $body = $this->fixture('delivered');
        $server = $this->signedHeaders($body);
        $server['HTTP_WEBHOOK_ID'] = 'msg_other';

        $this->postRaw($body, $server)->assertStatus(401);
    }

    public function test_the_secret_works_without_the_prefix(): void
    {
        config(['teneo.webhook.secret' => substr(self::SECRET, 6)]);
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body))->assertNoContent();
    }

    public function test_an_unsigned_request_is_never_accepted_when_the_secret_is_missing(): void
    {
        $this->fakeTeneoEvents();
        config(['teneo.webhook.secret' => null]);
        $body = $this->fixture('delivered');

        $this->postRaw($body, ['CONTENT_TYPE' => 'application/json'])->assertStatus(500);
        $this->postRaw($body, $this->signedHeaders($body))->assertStatus(500);
        Event::assertNotDispatched(MessageDelivered::class);
    }

    public function test_an_invalid_secret_is_a_configuration_error(): void
    {
        config(['teneo.webhook.secret' => 'whsec_not base64 !!']);
        $body = $this->fixture('delivered');

        $this->postRaw($body, $this->signedHeaders($body))->assertStatus(500);
    }
}
