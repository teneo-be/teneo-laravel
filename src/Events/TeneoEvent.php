<?php

namespace Teneo\Laravel\Events;

use Teneo\Laravel\Webhook\DeliveryEvent;

/**
 * Base of the events dispatched for the webhook. The event of the relay is in $event.
 */
abstract class TeneoEvent
{
    public function __construct(public readonly DeliveryEvent $event) {}
}
