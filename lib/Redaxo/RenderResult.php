<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use SeoAudit\Core\PageSnapshot;

/**
 * Ergebnis eines Prüf-Abrufs. Nur bei state = ok gibt es einen Snapshot.
 *
 * $reason ist ein Sprachschlüssel, optional gefolgt von einem Leerzeichen und
 * einem technischen Detail (Statuscode, Ziel, Meldung), z. B.
 * "seo_audit_unreachable_http 500". So landet er auch in state_reason;
 * Messages::reason() macht daraus den Text.
 */
final readonly class RenderResult
{
    public const OK = 'ok';
    public const UNREACHABLE = 'unreachable';
    public const REDIRECT = 'redirect';

    private const MAX_REASON = 255;

    public function __construct(
        public ?PageSnapshot $snapshot,
        public string $state,
        public ?string $reason = null,
        /** tatsächlich abgerufene Adresse; null, wenn kein Abruf stattfand */
        public ?string $url = null,
    ) {
    }

    public function withUrl(string $url): self
    {
        return new self($this->snapshot, $this->state, $this->reason, $url);
    }

    public static function ok(PageSnapshot $snapshot): self
    {
        return new self($snapshot, self::OK, null);
    }

    public static function unreachable(string $key, string $detail = ''): self
    {
        return new self(null, self::UNREACHABLE, self::reason($key, $detail));
    }

    public static function redirect(string $target): self
    {
        return new self(null, self::REDIRECT, self::reason('seo_audit_redirect', $target));
    }

    private static function reason(string $key, string $detail): string
    {
        $detail = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $detail));
        $reason = $detail === '' ? $key : $key . ' ' . $detail;

        return mb_strcut($reason, 0, self::MAX_REASON, 'UTF-8');
    }
}
