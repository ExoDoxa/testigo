<?php

namespace App\Webhooks;

/** HMAC-SHA256 over the raw body, sent as "sha256=<hex>". */
class Signature
{
    public const HEADER = 'X-Testigo-Signature';

    public static function make(string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    public static function matches(string $body, string $secret, ?string $given): bool
    {
        return is_string($given) && hash_equals(self::make($body, $secret), $given);
    }
}
