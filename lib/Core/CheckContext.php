<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Everything a check needs to know about the page under test, without touching REDAXO. */
final readonly class CheckContext
{
    /**
     * @param list<string> $synonyms
     * @param list<string> $expectedHreflangs language codes
     * @param list<string> $ownHosts
     * @param list<ProjectKeyword> $projectKeywords
     */
    public function __construct(
        // Keyword
        public ?string $keyword,
        public array $synonyms,
        public string $language,
        // Status
        public bool $offline,
        public bool $restricted,
        public bool $autoIndex,
        public bool $intentionalNoindex,
        public bool $intentionalCanonical,
        public ?bool $inSitemap,
        public bool $lengthExempt,
        // Languages and hosts
        public array $expectedHreflangs,
        public string $clangCode,
        public string $currentHost,
        public array $ownHosts,
        // Other
        public ?string $mainSelector,
        public string $slug,
        // Dependencies
        public Thresholds $thresholds,
        public SiteIndex $site,
        public MediaResolver $media,
        public LinkResolver $links,
        // Startseite der Domain (für Auszeichnung des Betreibers)
        public bool $isStartPage = false,
        // PDF-Titel aus dem Medienpool (null: nicht verfügbar)
        public ?PdfResolver $pdfs = null,
        // Keyword-Liste des Projekts für die Abdeckung
        public array $projectKeywords = [],
    ) {
    }
}
