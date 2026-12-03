<?php

namespace Teneo\Laravel\Mail;

use JsonException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;

/**
 * Turns the tag and metadata headers of Symfony Mailer into the two headers the relay returns in its webhooks:
 * one "X-Tag" (tags joined by commas) and one "X-Metadata" (one JSON object).
 */
trait EncodesTagsAndMetadata
{
    /**
     * The longest value that keeps the "X-Metadata" header on one line of 998 bytes. The relay itself keeps
     * up to 1000 bytes of a header value.
     */
    public const MAX_METADATA_BYTES = 986;

    /**
     * Returns a copy of the message with one "X-Tag" and one "X-Metadata" header, or the message itself when no
     * tag and no metadata was set. The message given by the application is never changed, and a header
     * "X-Tag" or "X-Metadata" that the sender added by hand is left alone when no tag or metadata was set.
     */
    private function withTeneoHeaders(RawMessage $message): RawMessage
    {
        if (! $message instanceof Message) {
            return $message;
        }

        $tags = [];
        $metadata = [];
        $metadataNames = [];

        foreach ($message->getHeaders()->all() as $name => $header) {
            if ($header instanceof TagHeader) {
                $tags[] = $header->getValue();
            } elseif ($header instanceof MetadataHeader) {
                $metadata[$header->getKey()] = $header->getValue();
                $metadataNames[$name] = true;
            }
        }

        if (! $tags && ! $metadata) {
            return $message;
        }

        $message = clone $message;
        $headers = $message->getHeaders();

        if ($tags) {
            foreach ($tags as $tag) {
                if (str_contains($tag, ',')) {
                    throw new TransportException(sprintf('The Teneo tag "%s" cannot contain a comma, because the tags of a message are sent as a comma-separated list.', $tag));
                }
            }

            $headers->remove('X-Tag');
            $headers->addTextHeader('X-Tag', implode(',', $tags));
        }

        if ($metadata) {
            try {
                // JSON_FORCE_OBJECT keeps numeric keys in an object; the default escaping keeps the value pure ASCII
                $value = json_encode($metadata, JSON_FORCE_OBJECT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new TransportException('The Teneo metadata cannot be encoded as JSON: '.$e->getMessage(), 0, $e);
            }

            if (strlen($value) > self::MAX_METADATA_BYTES) {
                throw new TransportException(sprintf('The Teneo metadata is %d bytes as JSON, the limit is %d bytes.', strlen($value), self::MAX_METADATA_BYTES));
            }

            foreach (array_keys($metadataNames) as $name) {
                $headers->remove($name);
            }
            $headers->addTextHeader('X-Metadata', $value);
        }

        return $message;
    }
}
