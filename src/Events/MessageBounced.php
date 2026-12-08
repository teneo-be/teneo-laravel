<?php

namespace Teneo\Laravel\Events;

final class MessageBounced extends TeneoEvent
{
    /**
     * True when Teneo advises to stop sending to this address (the mailbox or the domain does not exist or is disabled).
     * When false, the message was refused for a reason that is not about the address, so do not unsubscribe it.
     */
    public function isHardBounce(): bool
    {
        return $this->event->suppress === true;
    }
}
