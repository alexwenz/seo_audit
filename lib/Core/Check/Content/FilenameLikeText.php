<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

/** Erkennt Texte, die wie ein Dateiname aussehen. */
final class FilenameLikeText
{
    public static function matches(string $text): bool
    {
        $text = trim($text);
        if ($text === '' || str_contains($text, '@') || str_contains($text, '://')) {
            return false;
        }
        if (preg_match('/\.(png|jpe?g|gif|webp|svg|pdf|docx?|xlsx?|zip)$/i', $text) === 1) {
            return true;
        }

        return str_contains($text, '_') && preg_match('/\s/u', $text) !== 1;
    }
}
