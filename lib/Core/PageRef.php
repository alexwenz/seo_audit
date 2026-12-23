<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/**
 * Eine prüfbare Seite. Für "article" ist $id die Artikel-ID, für "url" die
 * Datensatz-ID (data_id) und $profile das url-Profil; sonst ist $profile 0.
 */
final readonly class PageRef
{
    public const TYPE_ARTICLE = 'article';
    public const TYPE_URL = 'url';

    public function __construct(
        public string $type,
        public int $id,
        public int $clang,
        public string $label,
        public int $profile = 0,
    ) {
    }

    /** Stabiler Schlüssel "<Typ>:<Profil>:<ID>:<Sprache>". */
    public function key(): string
    {
        return $this->type . ':' . $this->profile . ':' . $this->id . ':' . $this->clang;
    }

    /** Seite zu einem Schlüssel aus key(), ohne Namen; null, wenn er nicht passt. */
    public static function fromKey(string $key): ?self
    {
        if (preg_match('/^(' . self::TYPE_ARTICLE . '|' . self::TYPE_URL . '):(\d+):(\d+):(\d+)$/D', $key, $m) !== 1) {
            return null;
        }

        $ref = new self($m[1], (int) $m[3], (int) $m[4], '', (int) $m[2]);

        // Führende Nullen: key() liefert so etwas nie.
        return $ref->key() === $key ? $ref : null;
    }
}
