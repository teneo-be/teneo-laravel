# Teneo for Laravel

Send mail from Laravel through the Teneo relay, and receive signed delivery events back in near real-time.

- A `teneo` mail driver, over SMTP (the default) or over the Teneo submission API.
- Tags and metadata on every message, using the normal `Mailable` methods.
- A webhook endpoint that verifies the signature and fires one Laravel event per delivery event.
- `php artisan teneo:check` to test your relay login without sending any mail.

Sending needs no API key. Your relay login and its password are your credentials, for SMTP and for the API. An API key is only needed to set up webhooks from Laravel (see below).

## Requirements

- PHP 8.2 or higher
- Laravel 11, 12 or 13 (Laravel 13 needs PHP 8.3 or higher)
- A relay login from Teneo, which looks like `mailclass-<name>@tlsrelay.teneo.be`

## Credentials

Sending needs no API token. Every relay account has a login and a password, and these are your credentials for SMTP
(SMTP AUTH) and for the submission API alike.

1. Open the Relay accounts page of the Teneo console and create a relay account, or rotate the password of an existing one.
2. Copy the login, which looks like `mailclass-<name>@tlsrelay.teneo.be`, and the password. The password is shown once.
   If you lose it, rotate it on the same page.
3. Put them in `.env` as `TENEO_RELAY_LOGIN` and `TENEO_RELAY_PASSWORD` (see below).

The part of the login between `mailclass-` and `@` is the name of the relay account. It is the value you see as
`relayAccount` in webhook events. Do not have an account yet? Start at [teneo.be](https://www.teneo.be).

## Installation

```bash
composer require teneo/teneo-laravel
```

The service provider is discovered automatically. Add your credentials to `.env`:

```dotenv
MAIL_MAILER=teneo
TENEO_RELAY_LOGIN=mailclass-example@tlsrelay.teneo.be
TENEO_RELAY_PASSWORD=your-relay-password
TENEO_WEBHOOK_SECRET=whsec_...
```

`TENEO_WEBHOOK_SECRET` is only needed when you want to receive webhook events (see below).

Then add the mailer to `config/mail.php`:

```php
'mailers' => [
    'teneo' => [
        'transport' => 'teneo',
    ],
],
```

That is all. Any `Mail::to(...)->send(...)` or notification that uses the default mailer now goes through Teneo. To
use it next to another mailer, leave `MAIL_MAILER` alone and call `Mail::mailer('teneo')`.

To change the config file, publish it:

```bash
php artisan vendor:publish --tag=teneo-config
```

## SMTP or API

By default the driver talks SMTP to `tlsrelay.teneo.be` on port 587 with STARTTLS, and logs in with your relay login
and password. Your server must be allowed to make outgoing connections on port 587.

To send over the submission API instead (HTTPS on port 443, useful when port 587 is blocked), set `via`:

```php
'teneo' => [
    'transport' => 'teneo',
    'via' => 'api',
],
```

The API uses the same login and password. The package posts the complete message to the API, and a message is only
counted as sent when the API says it accepted it. If it does not, you get a `TransportException` with the error and the
reason the API gave. Both ways support Cc and Bcc, and a Bcc recipient never appears in the message headers.

A mailer entry may also carry its own `login` and `password` keys, which then win over the values in
`config/teneo.php`. Use this when one application sends through two relay logins.

## Tags and metadata

Tags and metadata are your own labels on a message. Teneo gives them back in the delivery events of that message
(delivered, bounced, expired, complained, dropped), so you can match an event to an order, a user or a campaign. Opens
and clicks do not carry them: match those on the message id.

```php
use Illuminate\Mail\Mailables\Envelope;

public function envelope(): Envelope
{
    return new Envelope(
        subject: 'Your order',
        tags: ['order', 'shipping'],
        metadata: ['customer' => 'c-1042', 'order' => '4821'],
    );
}
```

The fluent form works as well: `$mailable->tag('order')->metadata('customer', 'c-1042')`.

The package sends them as one `X-Tag` header (tags joined by commas) and one `X-Metadata` header (one JSON object).
Two limits apply, and the package throws a `TransportException` before sending when they are broken:

- A tag cannot contain a comma.
- The metadata, encoded as JSON, can be at most 986 bytes.

If you add an `X-Tag` or `X-Metadata` header yourself and use neither `tag()` nor `metadata()`, your header is sent as it is.

## Webhooks

Teneo posts the delivery events of your messages to an HTTPS address of your choice, in near real-time, as signed
batches. The package registers the endpoint for you:

```
POST https://your-app.example/teneo/webhook
```

1. In the Teneo console, add a webhook endpoint with that address.
2. Copy the secret that the console shows once (it starts with `whsec_`) into `TENEO_WEBHOOK_SECRET`.
3. Press "Send test event" in the console. Your application receives a `WebhookTestReceived` event.

The route has no session and no CSRF check. The signature is the authentication: a request without a valid signature
gets a 4xx answer and nothing is dispatched. If `TENEO_WEBHOOK_SECRET` is not set, the endpoint answers 500 and logs
the problem, it never accepts unsigned requests. A request whose timestamp is more than 5 minutes off is refused (see `TENEO_WEBHOOK_TOLERANCE` below to change this).
While you replace a secret, Teneo signs with the old and the new secret for 24 hours, and the package accepts both.

A correctly signed batch always gets a 204 answer, whatever is inside. A malformed event in a batch is logged and
skipped. This matters: Teneo disables an endpoint that keeps answering with errors for 5 days. Your listeners run
after the response is sent, and an exception in one listener does not stop the others.

Settings in `.env`:

```dotenv
TENEO_WEBHOOK_ENABLED=true     # false leaves the route out
TENEO_WEBHOOK_PREFIX=teneo     # the address becomes /<prefix>/webhook
TENEO_WEBHOOK_TOLERANCE=300    # seconds a request timestamp may differ from your clock
```

### Events

| Laravel event | When it fires |
| --- | --- |
| `Teneo\Laravel\Events\MessageDelivered` | The receiving server accepted the message. |
| `Teneo\Laravel\Events\MessageBounced` | The message bounced. |
| `Teneo\Laravel\Events\MessageExpired` | Teneo stopped trying after the retry period. |
| `Teneo\Laravel\Events\MessageDropped` | Teneo did not send the message, for example because the recipient is blocked. |
| `Teneo\Laravel\Events\MessageComplained` | The recipient reported the message as spam. |
| `Teneo\Laravel\Events\MessageOpened` | A recipient opened the message. Only when tracking is on, see [Opens and clicks](#opens-and-clicks). |
| `Teneo\Laravel\Events\MessageClicked` | A recipient clicked a link. Only when tracking is on, see [Opens and clicks](#opens-and-clicks). |
| `Teneo\Laravel\Events\WebhookTestReceived` | The test event of the console. |
| `Teneo\Laravel\Events\UnknownEventReceived` | An event type this version does not know yet. Nothing breaks when Teneo adds one. |

Every event has one public property, `$event`, a read-only `Teneo\Laravel\Webhook\DeliveryEvent`:

| Property | Content |
| --- | --- |
| `id` | The event id. |
| `type` | The event type, for example `message.delivered`. |
| `time` | When it happened, a `DateTimeImmutable`. |
| `recipient` | The recipient address, or null. A complaint has no recipient address. |
| `messageId` | The Message-ID of the message without angle brackets, or null. |
| `relayAccount` | The name of your relay account, or null. |
| `tags` | The tags you set, a list of strings. |
| `metadata` | The metadata you set, an array. |
| `headers` | The other message headers Teneo returned. |
| `category`, `permanent`, `suppress` | For bounces and expired messages: the bounce category, whether it is permanent, whether Teneo suppresses the address. |
| `smtpResponse` | The response of the receiving server, when there is one. |
| `reason` | For drops: why the message was dropped. |
| `payload` | The event exactly as Teneo sent it. |

`DeliveryEvent` also has methods for fields that used to be available only in `payload`. Each returns null when the
event does not carry the field:

| Method | Content |
| --- | --- |
| `smtpCode()`, `enhancedCode()` | The SMTP code (`550`) and the enhanced status code (`5.1.1`) of the answer of the receiving server. |
| `sendingIp()`, `queuedAt()` | The dedicated IP address the message left from, and when Teneo accepted the message. |
| `dropDetail()` | For drops: the reason in plain text. |
| `complaintSource()`, `complaintType()`, `complaintRecipientDomain()`, `complaintReportedAt()` | For complaints: the feedback loop (for example `JMRP`), the type in the report (for example `abuse`), the domain of the recipient and when it was reported. |
| `classification()`, `classificationReason()`, `trackingIp()`, `userAgent()`, `clickedUrl()` | For opens and clicks, see below. |

The message id is the same value that `SentMessage::getMessageId()` gives you when you send, so you can store it at send time
and find the message again when an event arrives. A complaint carries no recipient, so use the message id or your metadata.

### A listener

```php
use Illuminate\Support\Facades\Event;
use Teneo\Laravel\Events\MessageBounced;

// in a service provider, or as a listener class that Laravel discovers
Event::listen(MessageBounced::class, function (MessageBounced $e) {
    if ($e->event->permanent) {
        User::where('email', $e->event->recipient)->update(['email_valid' => false]);
    }

    logger()->info('Bounce', [
        'order' => $e->event->metadata['order'] ?? null,
        'category' => $e->event->category,
        'response' => $e->event->smtpResponse,
    ]);
});
```

A listener class can implement `ShouldQueue` as usual to do its work on a queue.

`MessageBounced` also has `isHardBounce()`, which is true when Teneo advises to stop sending to the address.

### Opens and clicks

`message.opened` and `message.clicked` are off by default. Tick them on the endpoint in the console. They also need
open and click tracking to be switched on for the relay account, otherwise there is nothing to send.

Teneo sends every open and every click, including automatic ones, and labels each of them. The label is in
`classification()` as a `Teneo\Laravel\Webhook\TrackingClassification` (`Person`, `PrivacyProxy` or `Bot`):

```php
use Illuminate\Support\Facades\Event;
use Teneo\Laravel\Events\MessageClicked;

Event::listen(MessageClicked::class, function (MessageClicked $e) {
    if (! $e->isHuman()) {
        return; // a mail privacy proxy or a scanner, not a person
    }

    logger()->info('Click', [
        'message' => $e->event->messageId,
        'url' => $e->url(),
        'ip' => $e->ip(),
        'user_agent' => $e->userAgent(),
        'reason' => $e->reason(),
    ]);
});
```

Both events have `isHuman()`, `isPrivacyProxy()`, `isBot()`, `classification()`, `reason()`, `ip()` and `userAgent()`.
`MessageClicked` adds `url()`, the complete clicked address with its query string. The IP address and user agent are
those of the opener or clicker, not of the mail server of the recipient. An event with a label this version does not
know has `classification()` null and counts as nothing.

The same open or click always has the same event id. Store the ids you have seen if a repeat would do harm.

## Set up the webhook automatically

Instead of adding the endpoint by hand in the console, the package can create it through the Teneo console API. Create
an API key with the `webhooks` scope in the console and set it:

```
TENEO_API_KEY=tk_live_...
```

Then run:

```bash
php artisan teneo:webhook:setup
```

By default this registers the package's own route (built from `APP_URL`, so that must be an `https` address) for all
events and all relay accounts. The command prints the signing secret (`whsec_...`) once. Put it in
`TENEO_WEBHOOK_SECRET`, or add `--write-env` to have the command write it to your `.env` file. Without that flag your
`.env` is never touched.

| Option | Meaning |
| --- | --- |
| `url` | Another https address instead of the package route |
| `--events=message.bounced,message.complained` | Only these event types (default: all) |
| `--accounts=shop` | Only these relay accounts (default: all) |
| `--description=...` | A label shown in the console |
| `--dry-run` | Show what would happen, change nothing |
| `--replace` | If the address already exists, give it a new signing secret (the old one keeps working for 24 hours) |
| `--write-env` | Write the new secret to `TENEO_WEBHOOK_SECRET` in `.env` |

If an endpoint for the address already exists, the command says so and changes nothing unless you pass `--replace`.
`php artisan teneo:webhook:list` shows your endpoints, and `php artisan teneo:webhook:delete we_abc123` deletes one
(it asks first, unless you pass `--force`). `php artisan teneo:check` also checks the API key when it is set.

Platforms can use the same client: `Teneo\Laravel\Api\Webhooks::fromConfig()` has `list()`, `create()`, `find()`,
`update()`, `delete()`, `replaceSecret()` and `sendTest()`. Failures throw `ConsoleException` (or `ConsoleUnauthorized`,
`ConsoleForbidden`, `ConsoleNotFound`, `ConsoleValidationFailed`) with the message of the API. The key is never part of
a message. `TENEO_CONSOLE_URL` changes the API address (default `https://console.teneo.be/api/v4`).

## Bounces, complaints and tracking for integrators

If you build a mail product on top of Teneo, this is how to read the events. It follows the Teneo webhook documentation.

| Event | What it means | What to do |
| --- | --- | --- |
| `message.bounced` with `suppress: true` | A hard bounce: the receiving server refused the message for good, because the mailbox or the domain does not exist or is disabled. | Stop sending to this address. |
| `message.bounced` with `suppress: false` | The receiving server refused this message, but for a reason that says nothing about the address: a full mailbox, a spam or policy block, content, a problem with the sender. Treat it as a soft bounce. | Do not unsubscribe the address. |
| `message.expired` | A soft bounce: Teneo kept trying for the whole retry period and the receiving server neither accepted nor refused the message. | Do not unsubscribe the address. |
| `message.dropped` | Not a bounce. Teneo did not send the message because of a Flow Protector rule or because the sender domain is not registered. No receiving server was contacted. | Fix the cause, the address itself is not at fault. |
| `message.complained` | A recipient marked the message as spam and the mailbox provider reported it. It has no recipient address, only the message id. | Stop sending to the recipient of that message. |
| `message.opened`, `message.clicked` with classification `person` | A real open or click. | Count it. |
| `message.opened`, `message.clicked` with classification `privacy_proxy` | A mail client or privacy proxy opened the message for the recipient, for example Apple Mail Privacy Protection. | Do not count it as a person. |
| `message.opened`, `message.clicked` with classification `bot` | A scanner or other automated fetch. | Do not count it. |

`bounce.category` says more about a bounce (`bad-mailbox`, `quota-issues`, `spam-related` and so on) and `suppress` is
Teneo's advice based on it: it is true for `bad-mailbox`, `bad-domain` and `inactive-mailbox` only. Teneo reports what
its own servers see. A server that accepts a message and bounces it later by mail sends that bounce to your return
address, not through the webhook.

### Matching events to your messages

- `messageId` of an event is the Message-ID of the message without the angle brackets (Teneo sends them with the
  brackets, the package removes them). It is the same value as `SentMessage::getMessageId()` in Laravel. It is null when
  Teneo has no logged Message-ID for the message, and a complaint carries nothing else to find the message by.
- `tags` and `metadata` give back what you sent in `X-Tag` and `X-Metadata`. They are returned unchanged on delivered,
  bounced, expired, dropped and complained events, without any setting on the endpoint. A complaint carries them only
  when the report of the mailbox provider includes the headers of the original message, and some providers remove them.
- Opens and clicks carry no message headers, so `tags` and `metadata` are empty there. Match them on `messageId`.
- Any other header can be copied into the events when you name it on the endpoint. It then appears in `headers`.

### Verifying a signature yourself

The middleware does this for the route of the package. If you receive Teneo webhooks some other way (a queue, another
route, a test), call the verifier directly:

```php
use Teneo\Laravel\Webhook\Signature;

$valid = Signature::verify(
    config('teneo.webhook.secret'),   // the whsec_ secret; a list of two while a secret is being replaced
    $request->headers->all(),         // webhook-id, webhook-timestamp and webhook-signature, in any case
    $request->getContent(),           // the raw body exactly as received
    300,                              // optional: seconds of tolerance, default teneo.webhook.tolerance
);
```

It returns a bool and throws `WebhookSecretMissing` when a secret is empty or not valid. `Signature::failure()` takes
the same arguments and returns why a request failed (`headers`, `timestamp` or `signature`) or null when it is valid.

## Check your setup

```bash
php artisan teneo:check
```

The command sends no mail. It checks that the relay login has the right shape, that port 587 of `tlsrelay.teneo.be`
answers, that the connection upgrades to TLS and that the login and password are accepted. If something is wrong it says
in plain words what, for example a wrong password or a firewall that blocks port 587. It also notes whether a webhook
secret is set. The exit code is 0 when everything is fine and 1 otherwise.

## When the package is installed but not configured

Installing the package never breaks your application. If the login or password is missing, the error appears when the
`teneo` mailer is first used, and it names the two `.env` keys to set.

## Testing

```bash
composer install
composer test      # PHPUnit
composer analyse   # Larastan, level 8, no baseline
composer lint      # Pint, check only
composer format    # Pint, fix
```

The tests never open a connection.

## License

MIT. See [LICENSE](LICENSE).
