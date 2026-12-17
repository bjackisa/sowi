<?php
declare(strict_types=1);

namespace Sowi\Support;

final class Crypto
{
    /** Tokens are stored as SHA-256 hashes; the raw value only ever lives with the client. */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Jackisa peer signature: "sha256=" + HMAC-SHA256(raw body, secret). */
    public static function peerSignature(string $rawBody, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    }

    public static function verifySignature(string $rawBody, ?string $header, string $secret): bool
    {
        if (!$header || $secret === '') {
            return false;
        }
        $provided = preg_replace('/^sha256=/i', '', trim($header)) ?? '';
        return (bool) preg_match('/^[0-9a-f]{64}$/i', $provided)
            && hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower($provided));
    }
}
