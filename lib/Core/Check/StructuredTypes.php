<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check;

use SeoAudit\Core\Check\Geo\JsonLdNodes;
use SeoAudit\Core\Html\Document;

/** Alle schema.org-Typen einer Seite (JSON-LD rekursiv, dazu Microdata), ohne Präfix. */
final class StructuredTypes
{
    /** @return list<string> */
    public static function present(Document $doc): array
    {
        $types = [];
        foreach (JsonLdNodes::parse($doc->jsonLd())['valid'] as $node) {
            self::collect($node, $types);
        }
        foreach ($doc->itemTypes() as $raw) {
            foreach (preg_split('/\s+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                $types[] = (string) preg_replace('~^(?:schema:|https?://(?:www\.)?schema\.org/)~i', '', rtrim($token, '/'));
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * Wahr, wenn ein gesuchter Typ vorkommt. Ein Eintrag mit „*“ am Anfang („*Organization“) gilt als
     * Endung: er trifft jeden vorhandenen Typ, der so endet.
     *
     * @param list<string> $present
     * @param list<string> $wanted
     */
    public static function has(array $present, array $wanted): bool
    {
        foreach ($wanted as $w) {
            if (str_starts_with($w, '*')) {
                $suffix = substr($w, 1);
                foreach ($present as $type) {
                    if ($suffix !== '' && str_ends_with($type, $suffix)) {
                        return true;
                    }
                }
            } elseif (in_array($w, $present, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $value
     * @param list<string> $types
     */
    private static function collect(array $value, array &$types): void
    {
        if (!array_is_list($value)) {
            foreach (JsonLdNodes::types($value) as $type) {
                $types[] = $type;
            }
        }
        foreach ($value as $key => $child) {
            if (is_array($child) && $key !== '@type') {
                self::collect($child, $types);
            }
        }
    }
}
