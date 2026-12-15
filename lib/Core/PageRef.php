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
}
