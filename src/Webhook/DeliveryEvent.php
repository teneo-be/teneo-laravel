<?php

namespace Teneo\Laravel\Webhook;

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * One event of a webhook batch, read-only. A field the event does not carry is null (or an empty list).
 */
final class DeliveryEvent
{
    /**
     * @param  list<string>  $tags  the tags set with Mailable::tag()
     * @param  array<string, mixed>  $metadata  the metadata set with Mailable::metadata()
     * @param  array<string, mixed>  $headers  the other message headers the relay returned
     * @param  array<string, mixed>  $payload  the event exactly as the relay sent it
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly DateTimeImmutable $time,
        public readonly ?string $recipient,
        public readonly ?string $messageId,
        public readonly ?string $relayAccount,
        public readonly array $tags,
        public readonly array $metadata,
        public readonly array $headers,
        public readonly ?string $category,
        public readonly ?bool $permanent,
        public readonly ?bool $suppress,
        public readonly ?string $smtpResponse,
        public readonly ?string $reason,
        public readonly array $payload,
    ) {}

    /**
     * Returns null when the payload lacks an id, a type, a time or a data object.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): ?self
    {
        $id = $payload['id'] ?? null;
        $type = $payload['type'] ?? null;
        $data = $payload['data'] ?? null;

        if (! is_string($id) || $id === '' || ! is_string($type) || $type === '' || ! is_array($data) || ($time = self::time($payload['timestamp'] ?? null)) === null) {
            return null;
        }

        $message = is_array($data['message'] ?? null) ? $data['message'] : [];
        $delivery = is_array($data['delivery'] ?? null) ? $data['delivery'] : [];
        $bounce = is_array($data['bounce'] ?? null) ? $data['bounce'] : [];
        $drop = is_array($data['drop'] ?? null) ? $data['drop'] : [];

        [$tags, $senderMetadata, $headers] = self::readHeaders(is_array($message['headers'] ?? null) ? $message['headers'] : []);

        return new self(
            id: $id,
            type: $type,
            time: $time,
            recipient: self::string($message['to'] ?? null),
            messageId: self::messageId($message['message_id'] ?? null),
            relayAccount: self::string($message['relay_account'] ?? null),
            tags: $tags,
            metadata: $senderMetadata,
            headers: $headers,
            category: self::string($bounce['category'] ?? null),
            permanent: is_bool($bounce['permanent'] ?? null) ? $bounce['permanent'] : null,
            suppress: is_bool($bounce['suppress'] ?? null) ? $bounce['suppress'] : null,
            smtpResponse: self::string($delivery['smtp_response'] ?? null),
            reason: self::string($drop['reason'] ?? null),
            payload: $payload,
        );
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        if (($time = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value)) !== false) {
            return $time;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The Message-ID without its angle brackets is the id of the message in Laravel and Symfony.
     */
    private static function messageId(mixed $value): ?string
    {
        $value = self::string($value);

        if ($value !== null && str_starts_with($value, '<') && str_ends_with($value, '>')) {
            $value = substr($value, 1, -1);
        }

        return $value === '' ? null : $value;
    }

    /**
     * Reads the "X-Tag" and "X-Metadata" headers, whatever the case of their names. A header that was
     * understood is left out of the returned headers, one that was not stays.
     *
     * @param  array<mixed>  $headers
     * @return array{list<string>, array<string, mixed>, array<string, mixed>}
     */
    private static function readHeaders(array $headers): array
    {
        $tags = [];
        $metadata = [];

        foreach ($headers as $name => $value) {
            if (! is_string($name) || ! is_string($value)) {
                continue;
            }

            if (strcasecmp($name, 'X-Tag') === 0) {
                $tags = array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $tag) => $tag !== ''));
                unset($headers[$name]);
            } elseif (strcasecmp($name, 'X-Metadata') === 0 && is_object(json_decode($value)) && is_array($decoded = json_decode($value, true))) {
                $metadata = $decoded;
                unset($headers[$name]);
            }
        }

        return [$tags, $metadata, $headers];
    }
}
