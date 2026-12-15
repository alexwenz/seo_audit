<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Ein Eintrag der Seitenleiste: eine Prüfung mit ihren Meldungen im Bucket rot oder gelb. */
final readonly class Entry
{
    /**
     * @param string $bucket 'red' (Error, Blocker) oder 'yellow' (Warning)
     * @param string $messageKey häufigste Meldung im Bucket
     * @param int $count Anzahl der Findings dieser Meldung
     * @param array<string, non-empty-list<Finding>> $blocks offene Findings je Meldungsschlüssel, die des Buckets zuerst
     */
    public function __construct(
        public string $checkId,
        public string $bucket,
        public Severity $worst,
        public int $impact,
        public string $messageKey,
        public int $count,
        public array $blocks,
    ) {
    }
}
