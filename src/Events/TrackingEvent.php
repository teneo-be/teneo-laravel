<?php

namespace Teneo\Laravel\Events;

use Teneo\Laravel\Webhook\TrackingClassification;

/**
 * Base of the open and click events. The relay sends every open and click, including automatic ones, and labels
 * each of them. Count only the ones for which isHuman() is true as a real open or click.
 */
abstract class TrackingEvent extends TeneoEvent
{
    /**
     * The label of the relay, or null when the event carries a label this version does not know.
     */
    public function classification(): ?TrackingClassification
    {
        return $this->event->classification();
    }

    /**
     * True when a person opened the message or clicked the link.
     */
    public function isHuman(): bool
    {
        return $this->classification() === TrackingClassification::Person;
    }

    /**
     * True when a mail client or privacy proxy fetched it for the recipient, for example Apple Mail Privacy Protection.
     */
    public function isPrivacyProxy(): bool
    {
        return $this->classification() === TrackingClassification::PrivacyProxy;
    }

    /**
     * True when a security scanner or another automated fetch caused it.
     */
    public function isBot(): bool
    {
        return $this->classification() === TrackingClassification::Bot;
    }

    /**
     * The short code that says why the event got its label.
     */
    public function reason(): ?string
    {
        return $this->event->classificationReason();
    }

    public function ip(): ?string
    {
        return $this->event->trackingIp();
    }

    public function userAgent(): ?string
    {
        return $this->event->userAgent();
    }
}
