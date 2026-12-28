<?php

namespace App\Support;

use RuntimeException;

/** Stable, URL-safe authenticated encryption for public-facing integer identifiers. */
final class OpaqueId
{
    public static function encode(int|string $id, string $scope): string
    {
        $plain = (string) $id;
        $key = self::key();
        $iv = substr(hash_hmac('sha256', $scope.'|'.$plain, $key, true), 0, 16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        if ($cipher === false) {
            throw new RuntimeException('Could not create a public identifier.');
        }

        $mac = substr(hash_hmac('sha256', $scope.'|'.$iv.$cipher, $key, true), 0, 12);

        return rtrim(strtr(base64_encode($iv.$cipher.$mac), '+/', '-_'), '=');
    }

    public static function decode(string $token, string $scope): ?int
    {
        $raw = base64_decode(strtr($token, '-_', '+/'), true);
        if ($raw === false || strlen($raw) < 44) {
            return null;
        }

        $iv = substr($raw, 0, 16);
        $mac = substr($raw, -12);
        $cipher = substr($raw, 16, -12);
        $key = self::key();
        $expected = substr(hash_hmac('sha256', $scope.'|'.$iv.$cipher, $key, true), 0, 12);

        if (! hash_equals($expected, $mac)) {
            return null;
        }

        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        return is_string($plain) && ctype_digit($plain) && (int) $plain > 0 ? (int) $plain : null;
    }

    public static function decodeOrLegacy(mixed $value, string $scope): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = (string) $value;

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : self::decode($value, $scope);
    }

    private static function key(): string
    {
        return hash('sha256', 'opaque-id|'.(string) config('app.key'), true);
    }
}
