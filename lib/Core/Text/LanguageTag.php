<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/** Sprachkürzel wie „de“, „de-AT“ oder „pt_BR“. */
final class LanguageTag
{
    /** Hauptsprache in Kleinbuchstaben, ohne Region und Schrift. */
    public static function primary(string $tag): string
    {
        $tag = trim($tag);

        return strtolower(substr($tag, 0, strcspn($tag, '-_')));
    }
}
