<?php

namespace Teneo\Laravel\Tests;

trait SignsWebhooks
{
    /**
     * @return array<string, string> the server variables of a signed request
     */
    protected function signedHeaders(string $body, ?string $secret = null, ?int $timestamp = null, string $id = 'msg_test_1'): array
    {
        $timestamp ??= time();
        $key = base64_decode(substr($secret ?? TestCase::SECRET, 6));
        $signature = 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));

        return [
            'HTTP_WEBHOOK_ID' => $id,
            'HTTP_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ];
    }

    protected function postRaw(string $body, array $server, string $uri = '/teneo/webhook')
    {
        return $this->call('POST', $uri, [], [], [], $server, $body);
    }
}
