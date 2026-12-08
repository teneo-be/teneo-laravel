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
    public const TOLERANCE_SECONDS = Signature::TOLERANCE_SECONDS;

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $secret = config('teneo.webhook.secret');

            $failure = Signature::failure(
                is_array($secret) ? array_values(array_filter($secret, 'is_string')) : (is_string($secret) ? $secret : ''),
                $request->headers->all(),
                $request->getContent(),
            );
        } catch (WebhookSecretMissing $e) {
            $this->logOnce($e->getMessage());

            return response('The webhook secret is not configured.', 500);
        }

        return match ($failure) {
            null => $next($request),
            Signature::FAILURE_HEADERS => response('Missing or invalid webhook headers.', 400),
            Signature::FAILURE_TIMESTAMP => response('The timestamp is outside the allowed time window.', 401),
            default => response('No signature matches.', 401),
        };
    }

    /**
     * The secret is a base64 encoded key, with or without the "whsec_" prefix.
     *
     * @throws WebhookSecretMissing
     */
    public static function decodeSecret(#[SensitiveParameter] mixed $secret): string
    {
        return Signature::decodeSecret($secret);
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
