<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check;

/**
 * Optionale Ergänzung zu CheckInterface für Projektprüfungen, die eine Meldung einer
 * Kernprüfung genauer treffen (z. B. die Download-Kachel statt „Linktext sieht aus wie ein Dateiname“).
 *
 * Der Auditor entfernt dann aus den Meldungen der genannten Prüfungen jede, deren Fundstelle
 * (Finding::$locator, ohne Rücksicht auf Groß-/Kleinschreibung, Leerraum und weiche Trennstriche)
 * mit der Fundstelle einer Warnung, eines Fehlers oder eines Blockers dieser Projektprüfung übereinstimmt.
 * Bleibt von einer Kernprüfung nichts übrig, gilt sie als „nicht anwendbar“ (Na).
 */
interface SupersedesFindings
{
    /** @return list<string> IDs der Kernprüfungen, deren Meldungen diese Prüfung ersetzt */
    public function supersedes(): array;
}
