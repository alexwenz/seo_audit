<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_extension_point;
use rex_file;
use rex_finder;
use rex_path;
use SeoAudit\Core\Html\SliceMarker;
use SeoAudit\Core\Value;

/**
 * Umschließt jeden Slice im Artikel-Zwischenspeicher mit einer Start- und
 * einer Endmarkierung (SliceMarker), damit ein Befund seinem Slice
 * zugeordnet werden kann.
 *
 * Beim Erzeugen des Zwischenspeichers (eval = false) ist der Inhalt von
 * SLICE_SHOW PHP-Code (`require rex_stream::factory(...);`), der erst beim
 * Abruf läuft. Die Markierung kommt deshalb als PHP-Anweisung davor und
 * danach hinein und wird nur ausgegeben, wenn der Abruf ein Prüfabruf ist.
 * Besucher bekommen sie nie. Fehlt das Addon später, verhindert
 * class_exists() einen Fehler, bis der Zwischenspeicher geleert ist.
 *
 * Alles andere (Backend-Editor, Vorschau im Eval-Modus: dort ist der Inhalt
 * schon HTML) bleibt unverändert.
 */
final class SliceMarkers
{
    /** Anfang des Inhalts beim Erzeugen, siehe rex_article_content_base::getStreamOutput(). */
    private const STREAM_PREFIX = 'require rex_stream::factory(';

    /**
     * Extension Point SLICE_SHOW.
     *
     * @param rex_extension_point<string> $ep
     */
    public static function onSliceShow(rex_extension_point $ep): string
    {
        $subject = (string) $ep->getSubject();
        $slice = Value::int($ep->getParam('slice_id', 0));
        if ($slice <= 0 || !str_starts_with(ltrim($subject), self::STREAM_PREFIX)) {
            return $subject;
        }

        return self::statement(SliceMarker::start($slice)) . $subject . "\n" . self::statement(SliceMarker::end($slice));
    }

    /**
     * Eine PHP-Anweisung, die $marker nur im Prüfabruf ausgibt. $marker
     * entsteht allein aus der Slice-ID (int) und wird per var_export als
     * String-Literal eingesetzt, nie als Text aus dem Inhalt.
     */
    private static function statement(string $marker): string
    {
        return 'if (\class_exists(\\' . AuditRequest::class . '::class) && \\' . AuditRequest::class . '::isAuditRequest()) { echo '
            . var_export($marker, true) . "; }\n";
    }
}
