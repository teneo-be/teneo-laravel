<?php

namespace Teneo\Laravel\Webhook;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;
use Teneo\Laravel\Exceptions\WebhookSecretMissing;
use Throwable;

/**
 * Verifies the Standard Webhooks signature of a request: HMAC-SHA256 over "<webhook-id>.<webhook-timestamp>.<raw body>".
 */
final class VerifySignature
{
    public const TOLERANCE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $key = self::decodeSecret(config('teneo.webhook.secret'));
        } catch (WebhookSecretMissing $e) {
            $this->logOnce($e->getMessage());

            return response('The webhook secret is not configured.', 500);
        }

        $id = (string) $request->headers->get('webhook-id', '');
        $timestamp = (string) $request->headers->get('webhook-timestamp', '');
        $signatures = trim((string) $request->headers->get('webhook-signature', ''));

        if ($id === '' || $signatures === '' || ! ctype_digit($timestamp)) {
            return response('Missing or invalid webhook headers.', 400);
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return response('The timestamp is outside the allowed time window.', 401);
        }

        // the raw body is signed, not a re-encoded copy of the JSON
        $expected = 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$request->getContent(), $key, true));

        // for a day after the secret is replaced the header carries a signature for each of the two secrets
        foreach (preg_split('/\s+/', $signatures) ?: [] as $signature) {
            if (hash_equals($expected, $signature)) {
                return $next($request);
            }
        }

        return response('No signature matches.', 401);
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

    private function logOnce(string $message): void
    {
        try {
            if (! Cache::add('teneo.webhook.secret_problem', true, 3600)) {
                return;
            }
        } catch (Throwable) {
            // no usable cache: log every time rather than never
        }

        Log::error($message);
    }
}
