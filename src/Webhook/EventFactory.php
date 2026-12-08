<?php

namespace Teneo\Laravel\Webhook;

use Teneo\Laravel\Events\MessageBounced;
use Teneo\Laravel\Events\MessageClicked;
use Teneo\Laravel\Events\MessageComplained;
use Teneo\Laravel\Events\MessageDelivered;
use Teneo\Laravel\Events\MessageDropped;
use Teneo\Laravel\Events\MessageExpired;
use Teneo\Laravel\Events\MessageOpened;
use Teneo\Laravel\Events\TeneoEvent;
use Teneo\Laravel\Events\UnknownEventReceived;
use Teneo\Laravel\Events\WebhookTestReceived;

final class EventFactory
{
    /**
     * Turns one item of a batch into a Laravel event, or returns null when the item is malformed.
     * Never throws: an unknown event type becomes an UnknownEventReceived event.
     */
    public static function make(mixed $item): ?TeneoEvent
    {
        if (! is_array($item) || ($event = DeliveryEvent::fromPayload($item)) === null) {
            return null;
        }

        return match ($event->type) {
            'message.delivered' => new MessageDelivered($event),
            'message.bounced' => new MessageBounced($event),
            'message.expired' => new MessageExpired($event),
            'message.dropped' => new MessageDropped($event),
            'message.opened' => new MessageOpened($event),
            'message.clicked' => new MessageClicked($event),
            'message.complained' => new MessageComplained($event),
            'webhook.test' => new WebhookTestReceived($event),
            default => new UnknownEventReceived($event),
        };
    }
}
