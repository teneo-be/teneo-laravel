<?php

namespace Teneo\Laravel\Api;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Teneo\Laravel\Exceptions\ApiKeyMissing;
use Teneo\Laravel\Exceptions\ConsoleException;
use Teneo\Laravel\Exceptions\ConsoleForbidden;
use Teneo\Laravel\Exceptions\ConsoleNotFound;
use Teneo\Laravel\Exceptions\ConsoleUnauthorized;
use Teneo\Laravel\Exceptions\ConsoleValidationFailed;

/**
 * Client for the webhook endpoints of the Teneo console API (v4). Needs an API key with the "webhooks" scope to change
 * anything, "read" or "webhooks" to list. The key is only ever sent as a Bearer token and is never put in a message.
 *
 * @phpstan-type Endpoint array<string, mixed>
 */
final class Webhooks
{
    /** The event types the console accepts. The API has no "all" shortcut, so this is what "all events" means. */
    public const EVENTS = [
        'message.delivered',
        'message.bounced',
        'message.expired',
        'message.dropped',
        'message.complained',
        'message.opened',
        'message.clicked',
    ];

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $baseUrl = 'https://console.teneo.be/api/v4',
    ) {}

    public static function fromConfig(): self
    {
        $key = config('teneo.api_key');
        $url = config('teneo.console_url');

        return new self(
            is_string($key) && trim($key) !== '' ? trim($key) : null,
            is_string($url) && trim($url) !== '' ? $url : 'https://console.teneo.be/api/v4',
        );
    }

    public function hasKey(): bool
    {
        return $this->apiKey !== null;
    }

    /**
     * @return list<Endpoint>
     */
    public function list(): array
    {
        $data = $this->send('get', '/webhooks')['data'] ?? [];

        return is_array($data) ? array_values($data) : [];
    }

    /**
     * @return Endpoint
     */
    public function find(string $id): array
    {
        return $this->send('get', '/webhooks/'.$id);
    }

    /**
     * Creates an endpoint. The answer holds the signing `secret` this once. The same idempotency key with the same body
     * returns the first answer for 24 hours, so a retry creates nothing new.
     *
     * @param  list<string>|null  $events  null means every event type
     * @param  list<string>|null  $accounts  relay account names, null means all
     * @return Endpoint
     */
    public function create(string $url, ?array $events = null, ?array $accounts = null, ?string $description = null, ?string $idempotencyKey = null): array
    {
        $body = ['url' => $url, 'events' => $events === null || $events === [] ? self::EVENTS : $events];
        if ($accounts !== null && $accounts !== []) {
            $body['accounts'] = $accounts;
        }
        if ($description !== null && $description !== '') {
            $body['description'] = $description;
        }

        return $this->send('post', '/webhooks', $body, ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid()]);
    }

    /**
     * Only the given fields change.
     *
     * @param  array<string, mixed>  $changes  url, events, accounts, description, state
     * @return Endpoint
     */
    public function update(string $id, array $changes): array
    {
        return $this->send('patch', '/webhooks/'.$id, $changes);
    }

    public function delete(string $id): void
    {
        $this->send('delete', '/webhooks/'.$id);
    }

    /**
     * The new secret is in the answer, once. The old one keeps signing next to it for 24 hours.
     *
     * @return Endpoint
     */
    public function replaceSecret(string $id): array
    {
        return $this->send('post', '/webhooks/'.$id.'/secret');
    }

    /**
     * Sends a signed webhook.test event. Only an active endpoint can be tested, 10 times a minute.
     *
     * @return array<string, mixed>
     */
    public function sendTest(string $id): array
    {
        return $this->send('post', '/webhooks/'.$id.'/test');
    }

    private function client(): PendingRequest
    {
        if ($this->apiKey === null) {
            throw new ApiKeyMissing;
        }

        return Http::withToken($this->apiKey)->acceptJson()->asJson()->timeout(20)->baseUrl(rtrim($this->baseUrl, '/'));
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $body = [], array $headers = []): array
    {
        $request = $this->client()->withHeaders($headers);

        try {
            $response = match ($method) {
                'get' => $request->get($path),
                'delete' => $request->delete($path),
                default => $request->{$method}($path, $body),
            };
        } catch (ConnectionException) {
            throw new ConsoleException('Cannot reach the Teneo console at '.rtrim($this->baseUrl, '/').'. Check your connection.');
        }

        if ($response->failed()) {
            throw $this->exceptionFor($response);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function exceptionFor(Response $response): ConsoleException
    {
        $status = $response->status();
        $error = $response->json('error');
        $code = is_array($error) && is_string($error['code'] ?? null) ? $error['code'] : null;
        $message = is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : 'The Teneo console answered HTTP '.$status.'.';

        $fields = [];
        if (is_array($error) && is_array($error['fields'] ?? null)) {
            foreach ($error['fields'] as $name => $problems) {
                $fields[(string) $name] = array_values(array_map(strval(...), (array) $problems));
            }
        }

        return match ($status) {
            401 => new ConsoleUnauthorized($message, $status, $code),
            403 => new ConsoleForbidden($message, $status, $code),
            404 => new ConsoleNotFound($message, $status, $code),
            422 => new ConsoleValidationFailed($message, $status, $code, $fields),
            default => new ConsoleException($message, $status, $code, $fields),
        };
    }
}
