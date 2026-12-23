<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

/**
 * Eine Zeile der Einrichtungs-Checkliste.
 *
 * @phpstan-type RowData array{probe?: bool, site?: string, credentials?: bool, ssl?: bool, backend?: ?string, command?: string, state?: string, list?: bool, ignore?: string, count?: int, id?: int, suggested?: list<int>, singles?: int, settings?: bool, system?: bool, base_urls?: bool}
 */
final readonly class Row
{
    /**
     * @param string  $text     Klartext, bei der Ausgabe schützen
     * @param bool    $declined vom Admin abgelehnt oder stummgeschaltet
     * @param RowData $data     Werte für Anzeige und Aktionen
     */
    public function __construct(
        public string $key,
        public State $state,
        public string $text,
        public bool $declined = false,
        public array $data = [],
    ) {
    }
}
