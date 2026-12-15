<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;

/**
 * Kurztitel und Erklärtexte je Meldungsart: `<messageKey>_title`, `_title_plural` ({0} = Anzahl)
 * und `_explain`. Eigene Prüfungen ohne diese Schlüssel fallen auf den ersten Satz der Meldung zurück.
 */
final class Titles
{
    /** Kurztitel als Klartext (beim Ausgeben escapen). */
    public static function entry(string $messageKey, int $count, string $fallbackText): string
    {
        if ($messageKey !== '') {
            if ($count > 1 && rex_i18n::hasMsg($messageKey . '_title_plural')) {
                return rex_i18n::rawMsg($messageKey . '_title_plural', (string) $count);
            }
            if (rex_i18n::hasMsg($messageKey . '_title')) {
                return rex_i18n::rawMsg($messageKey . '_title');
            }
        }

        // Der Rückfall kann gerendertes HTML (Messages::render) oder eine rohe Vorlage sein.
        $plain = html_entity_decode(strip_tags($fallbackText), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Display::firstSentence($plain, 80, rex_i18n::getLocale());
    }

    /** Erklärtext als sicheres HTML; null, wenn die Meldungsart keinen hat. */
    public static function explain(string $messageKey): ?string
    {
        $key = $messageKey . '_explain';
        if ($messageKey === '' || !rex_i18n::hasMsg($key)) {
            return null;
        }
        $html = rex_escape(rex_i18n::rawMsg($key), 'html_simplified');
        // Der Handlungsteil beginnt mit dieser Marke (Sprachschlüssel); sie wird fett dargestellt.
        $howTo = rex_escape(rex_i18n::rawMsg('seo_audit_explain_howto'), 'html_simplified');
        if (trim($html) === '') {
            return null;
        }

        return $howTo === '' ? $html : str_replace($howTo, '<b>' . $howTo . '</b>', $html);
    }
}
