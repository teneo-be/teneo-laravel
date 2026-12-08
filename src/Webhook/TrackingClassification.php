<?php

namespace Teneo\Laravel\Webhook;

/**
 * The label the relay puts on every open and click.
 */
enum TrackingClassification: string
{
    /** A real person opened the message or clicked a link. */
    case Person = 'person';

    /** A mail client or privacy proxy fetched it for the recipient, for example Apple Mail Privacy Protection. */
    case PrivacyProxy = 'privacy_proxy';

    /** A security scanner or another automated fetch. */
    case Bot = 'bot';
}
