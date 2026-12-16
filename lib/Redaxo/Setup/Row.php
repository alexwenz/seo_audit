<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

/** Eine Zeile der Einrichtungs-Checkliste. */
final readonly class Row
{
    /**
     * @param string               $text     Klartext, bei der Ausgabe schützen
     * @param bool                 $declined vom Admin abgelehnt oder stummgeschaltet
     * @param array<string, mixed> $data     Werte für Anzeige und Aktionen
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
