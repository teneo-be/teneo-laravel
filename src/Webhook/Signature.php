<?php

namespace Teneo\Laravel\Webhook;

use SensitiveParameter;
use Teneo\Laravel\Exceptions\WebhookSecretMissing;

/**
 * Verifies the Standard Webhooks signature of a Teneo webhook request: HMAC-SHA256 over
 * "<webhook-id>.<webhook-timestamp>.<raw body>". It needs no middleware and no request object, so it can be used
 * from a controller, a queue job or a test:
 *
 *     Signature::verify(config('teneo.webhook.secret'), $request->headers->all(), $request->getContent());
 */
final class Signature
{
    public const TOLERANCE_SECONDS = 300;

    public const FAILURE_HEADERS = 'headers';

    public const FAILURE_TIMESTAMP = 'timestamp';

    public const FAILURE_SIGNATURE = 'signature';

    /**
     * True when the request is correctly signed and recent enough.
     *
     * @param  string|list<string>  $secrets  the whsec_ secret, or both secrets while one is being replaced
     * @param  array<string, string|array<string|null>|null>  $headers  the request headers, in any case; a value may be a list
     * @param  string  $body  the raw body exactly as received
     * @param  int|null  $tolerance  seconds the timestamp may differ from now; null uses config('teneo.webhook.tolerance')
     *
     * @throws WebhookSecretMissing when a secret is empty or not valid
     */
    public static function verify(#[SensitiveParameter] string|array $secrets, array $headers, string $body, ?int $tolerance = null): bool
    {
        return self::failure($secrets, $headers, $body, $tolerance) === null;
    }

    /**
     * Like verify(), but says why a request fails: one of the FAILURE_ constants, or null when it is valid.
     *
     * @param  string|list<string>  $secrets
     * @param  array<string, string|array<string|null>|null>  $headers
     *
     * @throws WebhookSecretMissing
     */
    public static function failure(#[SensitiveParameter] string|array $secrets, array $headers, string $body, ?int $tolerance = null): ?string
    {
        $keys = array_map(static fn (mixed $secret): string => self::decodeSecret($secret), (array) $secrets);

        if ($keys === []) {
            throw new WebhookSecretMissing('No Teneo webhook secret was given.');
        }

        $id = self::header($headers, 'webhook-id');
        $timestamp = self::header($headers, 'webhook-timestamp');
        $signatures = self::header($headers, 'webhook-signature');

        if ($id === '' || $signatures === '' || ! ctype_digit($timestamp)) {
            return self::FAILURE_HEADERS;
        }

        $tolerance ??= self::configuredTolerance();

        if (abs(now()->getTimestamp() - (int) $timestamp) > $tolerance) {
            return self::FAILURE_TIMESTAMP;
        }

        // the raw body is signed, not a re-encoded copy of the JSON
        $signed = $id.'.'.$timestamp.'.'.$body;

        // for a day after a secret is replaced the header carries a signature for each of the two secrets
        foreach ($keys as $key) {
            $expected = 'v1,'.base64_encode(hash_hmac('sha256', $signed, $key, true));

            foreach (preg_split('/\s+/', $signatures) ?: [] as $signature) {
                if (hash_equals($expected, $signature)) {
                    return null;
                }
            }
        }

        return self::FAILURE_SIGNATURE;
    }

    /**
     * The secret is a base64 encoded key, with or without the "whsec_" prefix.
     *
     * @throws WebhookSecretMissing
     */
    public static function decodeSecret(#[SensitiveParameter] mixed $secret): string
    {
        if (! is_string($secret) || trim($secret) === '') {
            throw new WebhookSecretMissing('The Teneo webhook secret is not set. Set TENEO_WEBHOOK_SECRET in your .env file to the whsec_ secret of your webhook endpoint.');
        }

        $secret = trim($secret);
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);

        if ($key === false || $key === '') {
            throw new WebhookSecretMissing('The Teneo webhook secret is not valid. TENEO_WEBHOOK_SECRET must be the whsec_ value shown in the Teneo console.');
        }

        return $key;
    }

    public static function configuredTolerance(): int
    {
        $value = config('teneo.webhook.tolerance');

        return is_numeric($value) && (int) $value >= 0 ? (int) $value : self::TOLERANCE_SECONDS;
    }

    /**
     * @param  array<string, string|array<string|null>|null>  $headers
     */
    private static function header(array $headers, string $name): string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) !== 0) {
                continue;
            }

            if (is_array($value)) {
                $value = implode(' ', array_filter($value, 'is_string'));
            }

            return is_string($value) ? trim($value) : '';
        }

        return '';
    }
}
