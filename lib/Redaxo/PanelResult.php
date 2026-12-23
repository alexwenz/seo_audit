<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Ergebnis einer geprüften Seite für das Fragment seo_audit/panel.php. Sicheres HTML sind nur ring und in
 * den Gruppen die Texte, die PanelEntries so ausweist.
 *
 * @phpstan-import-type PanelGroup from PanelEntries
 *
 * @phpstan-type PanelArea array{key: string, name: string, score: ?int, color: string, status: string, counted: ?int, total: ?int}
 * @phpstan-type Snippet array{title: string, url: string, description: string, hasTitle: bool, hasDescription: bool}
 */
final readonly class PanelResult
{
    /**
     * @param list<PanelArea>  $areas
     * @param list<PanelGroup> $groups
     * @param ?string          $staleNote gesetzt, wenn die Angaben veraltet sind und neu geprüft wird
     * @param Snippet          $snippet
     */
    public function __construct(
        public ?int $score,
        public string $band,
        public string $ring,
        public array $areas,
        public array $groups,
        public ?string $blockerNote,
        public ?string $offlineNote,
        public ?string $staleNote,
        public ?string $staleNoteNoscript,
        public array $snippet,
    ) {
    }
}
