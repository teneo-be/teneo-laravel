<?php

namespace Teneo\Laravel\Events;

final class MessageClicked extends TrackingEvent
{
    /**
     * The complete address that was clicked, query string included.
     */
    public function url(): ?string
    {
        return $this->event->clickedUrl();
    }
}
