<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Meta;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\OtherPages;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Params der Meldungen duplicate und offline: count. Locator und pages: die anderen Seiten. */
final class TitleUniqueCheck implements CheckInterface
{
    public function id(): string
    {
        return 'meta.title_unique';
    }

    public function group(): Group
    {
        return Group::Meta;
    }

    public function weight(): int
    {
        return 2;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return false;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $text = $doc->title();
        if ($text === null || $text === '') {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_meta_title_unique_na')];
        }
        $others = $c->site->pagesWithTitle($text);
        if ($others === []) {
            return [new Finding($this->id(), Severity::Ok, 'seo_audit_meta_title_unique_ok')];
        }
        $params = ['count' => count($others)];
        $names = OtherPages::names($others);
        $keys = OtherPages::keys($others);
        if ($c->offline) {
            // Nicht öffentlich, also noch keine Konkurrenz: Das Ok hält das Gewicht in der Rechnung, der Hinweis nennt die andere Seite.
            return [
                new Finding($this->id(), Severity::Ok, 'seo_audit_meta_title_unique_ok_offline'),
                new Finding($this->id(), Severity::Info, 'seo_audit_meta_title_unique_offline', $params, $names, pages: $keys),
            ];
        }

        return [new Finding($this->id(), Severity::Warning, 'seo_audit_meta_title_unique_duplicate', $params, $names, FixTarget::SEO_META, draft: self::h1Draft($doc, $text), pages: $keys)];
    }

    /** Erste H1 der Seite (auch außerhalb des Hauptbereichs) als Titelvorschlag, wenn sie sich vom Titel unterscheidet. */
    private static function h1Draft(Document $doc, string $title): ?string
    {
        foreach ($doc->headings($doc->body()) as $heading) {
            if ($heading->level !== 1) {
                continue;
            }
            $h1 = trim($heading->text);
            if ($h1 === '') {
                return null;
            }
            $a = self::squash($h1);
            $b = self::squash($title);

            return $a === $b || str_contains($b, $a) ? null : $h1;
        }

        return null;
    }

    private static function squash(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $text) ?? $text, 'UTF-8');
    }
}
