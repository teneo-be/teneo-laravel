<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Teneo\Laravel\Events\MessageBounced;
use Teneo\Laravel\Events\MessageComplained;
use Teneo\Laravel\Events\MessageDelivered;
use Teneo\Laravel\Events\MessageDropped;
use Teneo\Laravel\Events\MessageExpired;
use Teneo\Laravel\Events\UnknownEventReceived;
use Teneo\Laravel\Events\WebhookTestReceived;

class WebhookControllerTest extends TestCase
{
    use SignsWebhooks;

    public function test_a_batch_dispatches_one_event_per_item_in_order(): void
    {
        $this->fakeTeneoEvents();

        $this->send($this->fixture('batch'))->assertNoContent();

        Event::assertDispatchedTimes(MessageDelivered::class, 1);
        Event::assertDispatchedTimes(MessageBounced::class, 1);
        Event::assertDispatchedTimes(MessageExpired::class, 1);
        Event::assertDispatchedTimes(MessageDropped::class, 1);
        Event::assertDispatchedTimes(MessageComplained::class, 1);
        Event::assertDispatchedTimes(WebhookTestReceived::class, 1);
        Event::assertDispatchedTimes(UnknownEventReceived::class, 1);
    }

    public function test_a_delivered_event_has_its_fields(): void
    {
        $event = $this->first('delivered', MessageDelivered::class)->event;

        $this->assertSame('evt_01JDK8Z7Q4M9A1B2C3D4E5F6G8', $event->id);
        $this->assertSame('message.delivered', $event->type);
        $this->assertSame('2026-12-02T07:52:26+00:00', $event->time->format('c'));
        $this->assertSame('anna@example.net', $event->recipient);
        $this->assertSame('956486994.5286.1795539476304@app.example.com', $event->messageId);
        $this->assertSame('orders', $event->relayAccount);
        $this->assertSame(['order', 'shipping'], $event->tags);
        $this->assertSame(['customer' => 'c-1042', 'order' => 4821], $event->metadata);
        $this->assertSame(['X-Order-Id' => '4821'], $event->headers);
        $this->assertStringContainsString('250 2.0.0 OK queued as 1A2B3C', $event->smtpResponse);
        $this->assertNull($event->category);
        $this->assertNull($event->permanent);
        $this->assertNull($event->reason);
        $this->assertSame('message.delivered', $event->payload['type']);
    }

    public function test_a_bounce_has_category_permanent_suppress_and_the_smtp_response(): void
    {
        $event = $this->first('bounced', MessageBounced::class)->event;

        $this->assertSame('bob@example.net', $event->recipient);
        $this->assertSame('bad-mailbox', $event->category);
        $this->assertTrue($event->permanent);
        $this->assertTrue($event->suppress);
        $this->assertStringStartsWith('550 5.1.1', $event->smtpResponse);
    }

    public function test_an_expired_event_has_its_bounce_fields(): void
    {
        $event = $this->first('expired', MessageExpired::class)->event;

        $this->assertSame('carol@example.net', $event->recipient);
        $this->assertSame('other', $event->category);
        $this->assertNotNull($event->permanent);
    }

    public function test_a_drop_has_a_reason(): void
    {
        $event = $this->first('dropped', MessageDropped::class)->event;

        $this->assertSame('recipient_blocked', $event->reason);
        $this->assertSame('dave@example.net', $event->recipient);
        $this->assertNull($event->smtpResponse);
    }

    public function test_a_complaint_has_no_recipient_but_a_message_id_and_headers(): void
    {
        $event = $this->first('complained', MessageComplained::class)->event;

        $this->assertNull($event->recipient);
        $this->assertSame('956486994.5289.1795539476308@app.example.com', $event->messageId);
        $this->assertSame(['order'], $event->tags);
        $this->assertSame(['customer' => 'c-1043'], $event->metadata);
        $this->assertSame(['X-Order-Id' => '4822'], $event->headers);
    }

    public function test_the_test_event_has_its_own_event(): void
    {
        $event = $this->first('test', WebhookTestReceived::class)->event;

        $this->assertSame('webhook.test', $event->type);
        $this->assertNull($event->recipient);
        $this->assertNull($event->messageId);
        $this->assertSame('we_01JDK8Z7Q4M9A1B2C3D4E5F6GE', $event->payload['data']['endpoint_id']);
    }

    public function test_an_unknown_type_becomes_an_unknown_event_with_the_raw_payload(): void
    {
        $event = $this->first('unknown', UnknownEventReceived::class)->event;

        $this->assertSame('message.deferred', $event->type);
        $this->assertSame('erin@example.net', $event->recipient);
        $this->assertSame('erin@example.net', $event->payload['data']['message']['to']);
    }

    public function test_null_fields_stay_null(): void
    {
        $event = $this->first('nullable', MessageDelivered::class)->event;

        $this->assertNull($event->messageId);
        $this->assertSame([], $event->tags);
        $this->assertSame([], $event->metadata);
    }

    public function test_a_malformed_item_is_logged_and_skipped_and_the_answer_is_still_204(): void
    {
        $this->fakeTeneoEvents();
        Log::spy();
        $batch = json_decode($this->fixture('delivered'), true);
        $batch['events'] = [
            'a string',
            ['type' => 'message.delivered'],
            ['id' => 'e1', 'type' => 'message.delivered', 'timestamp' => 'not a date', 'data' => []],
            ['id' => 'e2', 'type' => 'message.delivered', 'timestamp' => '2026-12-02T07:52:26Z', 'data' => 'nope'],
            $batch['events'][0],
        ];

        $this->send(json_encode($batch))->assertNoContent();

        Event::assertDispatchedTimes(MessageDelivered::class, 1);
        Log::shouldHaveReceived('warning')->times(4);
    }

    public function test_a_signed_body_that_is_not_a_batch_is_204_and_dispatches_nothing(): void
    {
        $this->fakeTeneoEvents();

        foreach (['not json', '"text"', '{"events":"x"}', '{"events":{"a":1}}', '[]', '{}', 'null'] as $body) {
            $this->send($body)->assertNoContent();
        }

        $this->assertNoTeneoEvents();
    }

    public function test_a_bare_list_of_events_is_accepted(): void
    {
        $this->fakeTeneoEvents();
        $batch = json_decode($this->fixture('batch'), true);

        $this->send(json_encode($batch['events']))->assertNoContent();

        Event::assertDispatched(MessageDelivered::class);
        Event::assertDispatched(MessageBounced::class);
    }

    public function test_a_listener_that_throws_does_not_stop_the_other_events(): void
    {
        $seen = [];
        Event::listen(MessageDelivered::class, fn () => throw new \RuntimeException('listener broke'));
        Event::listen(MessageBounced::class, function (MessageBounced $event) use (&$seen) {
            $seen[] = $event->event->recipient;
        });

        $this->withoutExceptionHandling()->send($this->fixture('batch'))->assertNoContent();

        $this->assertSame(['bob@example.net'], $seen);
    }

    public function test_an_unsigned_batch_dispatches_nothing(): void
    {
        $this->fakeTeneoEvents();

        $this->postRaw($this->fixture('batch'), ['CONTENT_TYPE' => 'application/json'])->assertStatus(400);

        $this->assertNoTeneoEvents();
    }

    private function send(string $body)
    {
        return $this->postRaw($body, $this->signedHeaders($body));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function first(string $fixture, string $class): object
    {
        $found = [];
        $this->fakeTeneoEvents();

        $this->send($this->fixture($fixture))->assertNoContent();

        Event::assertDispatched($class, function ($event) use (&$found) {
            $found[] = $event;

            return true;
        });

        return $found[0];
    }
}
