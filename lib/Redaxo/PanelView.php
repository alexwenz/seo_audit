<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/** Angaben für das Fragment seo_audit/panel.php. Klartext, maskiert wird im Fragment; nur stateReason ist sicheres HTML. */
final readonly class PanelView
{
    /**
     * @param list<string> $keywordSuggestions
     * @param ?PanelResult $result null ohne Ergebnis (nicht erreichbar, Weiterleitung); dann gelten stateTitle und stateReason
     */
    public function __construct(
        public int $clang,
        public string $keyword,
        public string $synonyms,
        public bool $canEdit,
        public array $keywordSuggestions,
        public string $checkedAt,
        public string $checkedAgo,
        public string $stateTitle,
        public string $stateReason,
        public ?PanelResult $result,
    ) {
    }
}
