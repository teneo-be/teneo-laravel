<?php

namespace Teneo\Laravel\Check;

/**
 * The outcome of talking to the relay. The stage says how far the probe got: "connect" (port 587 answers),
 * "smtp" (the conversation after connecting, including STARTTLS) and "auth" (login and password accepted).
 */
final class ProbeResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $stage,
        public readonly string $detail = '',
    ) {}

    public static function ok(): self
    {
        return new self(true, 'auth');
    }

    public static function failed(string $stage, string $detail = ''): self
    {
        return new self(false, $stage, $detail);
    }
}
