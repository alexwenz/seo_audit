<?php

declare(strict_types=1);

namespace SeoAudit\Core;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\SupersedesFindings;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Text\KeywordMatcher;
use Throwable;

final class Auditor
{
    /** Runs normally even on restricted pages. */
    private const RESTRICTED_EXEMPT = 'index.restricted_exposed';

    /** @param list<CheckInterface> $checks */
    public function __construct(private readonly array $checks)
    {
    }

    public function audit(PageSnapshot $page, CheckContext $c): AuditResult
    {
        $doc = Document::fromHtml($page->html);
        $main = $doc->main($c->mainSelector);

        $results = [];
        foreach ($this->checks as $check) {
            $results[] = [$check, $this->runCheck($check, $doc, $main, $page, $c)];
        }
        $results = self::applySupersedes($results);

        $findings = [];
        $outcomes = [];
        foreach ($results as [$check, $own]) {
            foreach ($own as $f) {
                $findings[] = $f;
            }
            $outcomes[] = new CheckOutcome(
                $check->id(),
                $check->group(),
                $check->weight(),
                Severity::worst(...array_map(static fn (Finding $f): Severity => $f->severity, $own)),
            );
        }

        $mediaFiles = [];
        foreach ($doc->images($main->element) as $img) {
            $info = $c->media->resolve($img->src);
            if ($info !== null && !in_array($info->fileName, $mediaFiles, true)) {
                $mediaFiles[] = $info->fileName;
            }
        }

        [$mentions, $linkedArticles, $coverageComplete] = self::coverage($doc, $main, $c);

        return new AuditResult(
            $findings,
            Scorer::lights($outcomes),
            Scorer::score($outcomes),
            $doc->title(),
            $doc->meta('description'),
            $mediaFiles,
            $mentions,
            $linkedArticles,
            $coverageComplete,
            Scorer::report($outcomes, $findings),
        );
    }

    /**
     * Erwähnte Projekt-Keywords (aus den sichtbaren Textblöcken, wie die Links) und
     * verlinkte Artikel im Hauptinhalt. Ein Fehler hier darf die Prüfung nicht
     * kippen: Die betroffene Liste bleibt leer und $complete ist false.
     *
     * @return array{list<int>, list<int>, bool} Erwähnungen, Artikel-IDs, vollständig
     */
    private static function coverage(Document $doc, Html\MainArea $main, CheckContext $c): array
    {
        $complete = true;
        $mentions = [];
        try {
            $matcher = new KeywordMatcher($c->language);
            foreach ($doc->blockTexts($main->element) as $text) {
                foreach (KeywordMentions::find($text, $c->projectKeywords, $matcher) as $id) {
                    if (!in_array($id, $mentions, true)) {
                        $mentions[] = $id;
                    }
                }
            }
        } catch (Throwable) {
            $mentions = [];
            $complete = false;
        }

        $articles = [];
        try {
            foreach ($doc->links($main->element) as $link) {
                $target = $c->links->resolve($link->href);
                if ($target->kind === LinkKind::InternalOnline && $target->page !== null && !in_array($target->page->id, $articles, true)) {
                    $articles[] = $target->page->id;
                }
            }
        } catch (Throwable) {
            $articles = [];
            $complete = false;
        }

        return [$mentions, $articles, $complete];
    }

    /**
     * Entfernt Meldungen von Kernprüfungen, die eine Projektprüfung (SupersedesFindings) für
     * dieselbe Fundstelle genauer meldet.
     *
     * @param list<array{CheckInterface, non-empty-list<Finding>}> $results
     *
     * @return list<array{CheckInterface, non-empty-list<Finding>}>
     */
    private static function applySupersedes(array $results): array
    {
        /** @var array<string, array<string, true>> $locators Ziel-Check-ID => normalisierte Fundstellen */
        $locators = [];
        foreach ($results as [$check, $own]) {
            if (!$check instanceof SupersedesFindings) {
                continue;
            }
            try {
                /** @var array<mixed> $targets Projektprüfung: der Inhalt der Liste ist nicht gesichert */
                $targets = $check->supersedes();
            } catch (Throwable) {
                continue;
            }
            foreach ($own as $f) {
                if ($f->locator === null || !in_array($f->severity, [Severity::Warning, Severity::Error, Severity::Blocker], true)) {
                    continue;
                }
                foreach ($targets as $target) {
                    if (!is_string($target) || $target === '') {
                        continue;
                    }
                    $locators[$target][self::normalizeLocator($f->locator)] = true;
                }
            }
        }
        if ($locators === []) {
            return $results;
        }

        foreach ($results as $i => [$check, $own]) {
            $id = $check->id();
            if (!isset($locators[$id])) {
                continue;
            }
            $kept = array_values(array_filter(
                $own,
                static fn (Finding $f): bool => $f->locator === null || !isset($locators[$id][self::normalizeLocator($f->locator)]),
            ));
            if (count($kept) === count($own)) {
                continue;
            }
            $results[$i] = [$check, $kept !== [] ? $kept : [new Finding($id, Severity::Na, 'seo_audit_na_superseded')]];
        }

        return $results;
    }

    private static function normalizeLocator(string $locator): string
    {
        $locator = str_replace(["\u{00AD}", "\u{00A0}"], ['', ' '], $locator);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $locator)));
    }

    /** @return non-empty-list<Finding> */
    private function runCheck(CheckInterface $check, Document $doc, Html\MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $id = $check->id();
        $group = $check->group();

        if ($c->restricted && $id !== self::RESTRICTED_EXEMPT
            && in_array($group, [Group::Meta, Group::Index, Group::Keyword, Group::Geo], true)) {
            return [new Finding($id, Severity::Na, 'seo_audit_na_restricted')];
        }
        try {
            if ($c->offline && $check->statusDependent($c)) {
                return [new Finding($id, Severity::Na, 'seo_audit_na_offline')];
            }
            if (trim((string) $c->keyword) === '' && $group === Group::Keyword) {
                return [new Finding($id, Severity::Na, 'seo_audit_na_no_keyword')];
            }

            /** @var list<Finding> $result Projektprüfung: die Liste kann trotz Vertrag leer sein */
            $result = $check->run($doc, $main, $page, $c);
            if ($result === []) {
                return [new Finding($id, Severity::Info, 'seo_audit_check_failed', ['detail' => 'no finding returned'])];
            }
            return $result;
        } catch (Throwable $e) {
            return [new Finding($id, Severity::Info, 'seo_audit_check_failed', ['detail' => $e->getMessage()])];
        }
    }
}
