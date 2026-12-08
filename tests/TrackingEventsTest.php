<?php

namespace Teneo\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use Teneo\Laravel\Events\MessageClicked;
use Teneo\Laravel\Events\MessageDelivered;
use Teneo\Laravel\Events\MessageOpened;
use Teneo\Laravel\Events\UnknownEventReceived;
use Teneo\Laravel\Webhook\EventFactory;
use Teneo\Laravel\Webhook\TrackingClassification;

class TrackingEventsTest extends TestCase
{
    use SignsWebhooks;

    public function test_an_open_is_a_typed_event_with_its_tracking_data(): void
    {
        $opened = $this->only('opened', MessageOpened::class);

        $this->assertSame('message.opened', $opened->event->type);
        $this->assertSame('anna@example.net', $opened->event->recipient);
        $this->assertSame('956486994.5286.1795539476304@app.example.com', $opened->event->messageId);
        $this->assertSame(TrackingClassification::PrivacyProxy, $opened->classification());
        $this->assertSame('engine_privacy_flag', $opened->reason());
        $this->assertSame('17.58.63.12', $opened->ip());
        $this->assertStringContainsString('Macintosh', (string) $opened->userAgent());
        $this->assertTrue($opened->isPrivacyProxy());
        $this->assertFalse($opened->isHuman());
        $this->assertFalse($opened->isBot());
    }

    public function test_the_headers_of_an_open_are_empty(): void
    {
        $opened = $this->only('opened', MessageOpened::class);

        $this->assertSame([], $opened->event->headers);
        $this->assertSame([], $opened->event->tags);
        $this->assertSame([], $opened->event->metadata);
    }

    public function test_a_click_by_a_person_has_the_complete_url(): void
    {
        $clicked = $this->only('clicked', MessageClicked::class);

        $this->assertTrue($clicked->isHuman());
        $this->assertSame(TrackingClassification::Person, $clicked->classification());
        $this->assertSame('default', $clicked->reason());
        $this->assertSame('198.51.100.17', $clicked->ip());
        $this->assertSame('https://www.example.com/orders/4821?utm_source=mail', $clicked->url());
        $this->assertSame('https://www.example.com/orders/4821?utm_source=mail', $clicked->event->clickedUrl());
    }

    public function test_a_batch_with_delivered_opened_clicked_and_unknown_events_is_dispatched_in_full(): void
    {
        $this->fakeTeneoEvents();

        $this->send($this->fixture('tracking-batch'))->assertNoContent();

        Event::assertDispatchedTimes(MessageDelivered::class, 1);
        Event::assertDispatchedTimes(MessageOpened::class, 1);
        Event::assertDispatchedTimes(MessageClicked::class, 2);
        Event::assertDispatchedTimes(UnknownEventReceived::class, 1);
    }

    public function test_a_scanner_click_is_a_bot_and_not_human(): void
    {
        $batch = json_decode($this->fixture('tracking-batch'), true);
        $event = EventFactory::make($batch['events'][3]);

        $this->assertInstanceOf(MessageClicked::class, $event);
        $this->assertTrue($event->isBot());
        $this->assertFalse($event->isHuman());
        $this->assertSame('known_bot', $event->reason());
        $this->assertSame('https://www.example.com/unsubscribe', $event->url());
    }

    public function test_an_unknown_label_is_neither_human_nor_bot(): void
    {
        $batch = json_decode($this->fixture('clicked'), true);
        $batch['events'][0]['data']['tracking']['classification'] = 'something_new';

        $event = EventFactory::make($batch['events'][0]);

        $this->assertInstanceOf(MessageClicked::class, $event);
        $this->assertNull($event->classification());
        $this->assertFalse($event->isHuman());
        $this->assertFalse($event->isBot());
        $this->assertFalse($event->isPrivacyProxy());
        $this->assertSame('something_new', $event->event->payload['data']['tracking']['classification']);
    }

    public function test_an_open_without_tracking_data_does_not_fail(): void
    {
        $event = EventFactory::make([
            'id' => 'evt_x',
            'type' => 'message.opened',
            'timestamp' => '2026-12-02T16:30:12Z',
            'data' => ['message' => ['message_id' => null, 'to' => 'anna@example.net', 'headers' => []]],
        ]);

        $this->assertInstanceOf(MessageOpened::class, $event);
        $this->assertNull($event->classification());
        $this->assertNull($event->ip());
        $this->assertNull($event->userAgent());
        $this->assertNull($event->event->messageId);
    }

    public function test_the_other_events_have_no_tracking_data(): void
    {
        $batch = json_decode($this->fixture('tracking-batch'), true);
        $delivered = EventFactory::make($batch['events'][0]);

        $this->assertNull($delivered->event->classification());
        $this->assertNull($delivered->event->clickedUrl());
    }

    public function test_the_delivery_details_are_typed(): void
    {
        $batch = json_decode($this->fixture('batch'), true);
        [$delivered, $bounced, $expired, $dropped, $complained] = array_map(EventFactory::make(...), array_slice($batch['events'], 0, 5));

        $this->assertSame(250, $delivered->event->smtpCode());
        $this->assertSame('2.0.0', $delivered->event->enhancedCode());
        $this->assertSame('203.0.113.24', $delivered->event->sendingIp());
        $this->assertSame('2026-12-02T07:52:20+00:00', $delivered->event->queuedAt()?->format('c'));

        $this->assertSame(550, $bounced->event->smtpCode());
        $this->assertSame('5.1.1', $bounced->event->enhancedCode());
        $this->assertTrue($bounced->isHardBounce());

        $this->assertSame(451, $expired->event->smtpCode());
        $this->assertSame('4.7.1', $expired->event->enhancedCode());

        $this->assertSame('Recipient blocked by the ACME list (#5.7.1)', $dropped->event->dropDetail());
        $this->assertNull($dropped->event->smtpCode());

        $this->assertSame('JMRP', $complained->event->complaintSource());
        $this->assertSame('abuse', $complained->event->complaintType());
        $this->assertSame('example.net', $complained->event->complaintRecipientDomain());
        $this->assertSame('2026-12-02T07:52:30+00:00', $complained->event->complaintReportedAt()?->format('c'));
    }

    public function test_a_bounce_that_is_not_about_the_address_is_not_a_hard_bounce(): void
    {
        $batch = json_decode($this->fixture('batch'), true);
        $payload = $batch['events'][1];
        $payload['data']['bounce'] = ['category' => 'quota-issues', 'permanent' => true, 'suppress' => false];

        $this->assertFalse(EventFactory::make($payload)->isHardBounce());
    }

    public function test_a_missing_smtp_code_is_null(): void
    {
        $batch = json_decode($this->fixture('batch'), true);
        $payload = $batch['events'][0];
        $payload['data']['delivery']['smtp_code'] = null;
        $payload['data']['delivery']['enhanced_code'] = null;

        $event = EventFactory::make($payload)->event;

        $this->assertNull($event->smtpCode());
        $this->assertNull($event->enhancedCode());
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function only(string $fixture, string $class): object
    {
        $batch = json_decode($this->fixture($fixture), true);
        $event = EventFactory::make($batch['events'][0]);

        $this->assertInstanceOf($class, $event);

        return $event;
    }

    private function send(string $body)
    {
        return $this->postRaw($body, $this->signedHeaders($body));
    }
}
