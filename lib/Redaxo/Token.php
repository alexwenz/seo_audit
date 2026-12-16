<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use InvalidArgumentException;

/**
 * Kurzlebiges HMAC-Token für interne Prüf-Requests.
 * Format: "<exp>.<hex hmac sha256>", signiert wird "<origin>\n<Pfad>\n<exp>",
 * bei einem Abruf für eine andere Domain zusätzlich "\n<Origin der Domain>".
 * Das Token gilt nur für genau eine Origin, einen Pfad (ohne Query und
 * Fragment, rawurldecode, leer = "/") und diese Domain.
 */
final class Token
{
    public const MAX_TTL = 600;
    public const MIN_SECRET_LENGTH = 32;

    public function __construct(private readonly string $secret)
    {
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new InvalidArgumentException('Secret too short (min ' . self::MIN_SECRET_LENGTH . ' bytes).');
        }
    }

    public function create(string $origin, string $path, int $ttl = 300, ?int $now = null, string $domain = ''): string
    {
        if ($ttl < 1 || $ttl > self::MAX_TTL) {
            throw new InvalidArgumentException('TTL must be between 1 and ' . self::MAX_TTL . ' seconds.');
        }
        $exp = ($now ?? time()) + $ttl;

        return $exp . '.' . $this->sign($origin, self::normalizePath($path), (string) $exp, $domain);
    }

    public function verify(string $token, string $origin, string $path, ?int $now = null, string $domain = ''): bool
    {
        if (1 !== preg_match('/^(\d{1,10})\.([0-9a-f]{64})\z/', $token, $m)) {
            return false;
        }
        // Nur kanonische Zahlen (keine führenden Nullen).
        if ((string) (int) $m[1] !== $m[1]) {
            return false;
        }
        $now ??= time();
        $exp = (int) $m[1];
        if ($exp < $now || $exp > $now + self::MAX_TTL) {
            return false;
        }

        return hash_equals($this->sign($origin, self::normalizePath($path), $m[1], $domain), $m[2]);
    }

    /** rawurldecode, ohne Query und Fragment, leerer Pfad = "/". */
    public static function normalizePath(string $path): string
    {
        $cut = strcspn($path, '?#');
        $path = rawurldecode(substr($path, 0, $cut));

        return '' === $path ? '/' : $path;
    }

    private function sign(string $origin, string $path, string $exp, string $domain): string
    {
        return hash_hmac('sha256', $origin . "\n" . $path . "\n" . $exp . ($domain !== '' ? "\n" . $domain : ''), $this->secret);
    }
}
