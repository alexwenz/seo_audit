<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_addon;
use rex_i18n;
use rex_media;
use rex_media_manager;
use SeoAudit\Core\CheckImpact;
use SeoAudit\Core\Entry;
use SeoAudit\Core\EntryBuilder;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Scorer;
use SeoAudit\Core\Severity;
use Throwable;

/**
 * Befundgruppen der Seitenleiste aus einer gespeicherten Zeile: rot und gelb als Einträge je
 * Prüfung (mit Hebel), grün und Info als einfache Liste. Texte sind fertig: `text`, `name` und
 * `explain` sind sicheres HTML, alles andere Klartext.
 *
 * @phpstan-import-type Page from PageLinks
 *
 * @phpstan-type PlainItem array{text: string, locator: string, fixUrl: ?string, pages: list<Page>, pagesMore: int}
 * @phpstan-type PanelItem array{text: ?string, name: ?string, context: ?string, thumb: ?string, fixUrl: ?string, fixLabel: string, sliceUrl: ?string, draft: ?string, draftLabel: ?string, copyField: ?string, pages: list<Page>, pagesMore: int}
 * @phpstan-type PanelBlock array{explain: ?string, example: ?array{before: string, after: string}, outline: ?list<array{level: int, text: string, jump: bool}>, items: non-empty-list<PanelItem>}
 * @phpstan-type PanelEntry array{checkId: string, title: string, sub: string, severity: string, area: ?string, where: ?string, impact: int, color: string, blocks: list<PanelBlock>}
 * @phpstan-type PanelGroup array{key: string, label: string, open: true, entries: list<PanelEntry>}|array{key: string, label: string, open: false, items: list<PlainItem>}
 */
final class PanelEntries
{
    /**
     * @param array<string, scalar|null> $row
     * @param bool $allPages siehe PageLinks::forFinding()
     * @return array{groups: list<PanelGroup>, blockerNote: ?string, offlineNote: ?string}
     */
    public static function forRow(PageRef $ref, array $row, bool $allPages = false): array
    {
        $findings = self::findings($row);
        $impacts = self::impacts($row);

        $red = [];
        $yellow = [];
        $blockers = [];
        $errors = [];
        foreach (EntryBuilder::build($findings, $impacts) as $entry) {
            $view = self::entry($ref, $entry, $impacts[$entry->checkId] ?? null, $allPages);
            if ($entry->bucket === 'red') {
                $red[] = $view;
            } else {
                $yellow[] = $view;
            }
            if ($entry->worst === Severity::Blocker) {
                $blockers[] = self::capTitle($ref, $entry);
            }
            // Nur Fehler mit Gewicht deckeln (wie Scorer::score); ohne Hebeldaten (alter Stand) keine Liste.
            if ($entry->worst === Severity::Error && ($impacts[$entry->checkId] ?? null)?->weight > 0) {
                $errors[] = self::capTitle($ref, $entry);
            }
        }

        $green = [];
        $info = [];
        foreach ($findings as $finding) {
            if ($finding->severity === Severity::Ok) {
                $green[] = self::plainItem($ref, $finding, $allPages);
            } elseif (!in_array($finding->severity, [Severity::Warning, Severity::Error, Severity::Blocker], true)) {
                $info[] = self::plainItem($ref, $finding, $allPages);
            }
        }

        $groups = [];
        foreach (['red' => $red, 'yellow' => $yellow] as $key => $entries) {
            if ($entries !== []) {
                $groups[] = [
                    'key' => $key,
                    'label' => rex_i18n::rawMsg('seo_audit_group_' . $key, (string) count($entries)),
                    'open' => true,
                    'entries' => $entries,
                ];
            }
        }
        foreach (['green' => $green, 'info' => $info] as $key => $items) {
            if ($items !== []) {
                $groups[] = [
                    'key' => $key,
                    'label' => rex_i18n::rawMsg('seo_audit_group_' . $key, (string) count($items)),
                    'open' => false,
                    'items' => $items,
                ];
            }
        }

        return [
            'groups' => $groups,
            'blockerNote' => self::capNote($row, $blockers, $errors),
            'offlineNote' => isset($row['score']) ? self::offlineNote($findings) : null,
        ];
    }

    /**
     * @param array<string, scalar|null> $row
     * @return list<Finding>
     */
    private static function findings(array $row): array
    {
        $decoded = json_decode((string) ($row['findings'] ?? '[]'), true);
        $findings = [];
        foreach (is_array($decoded) ? $decoded : [] as $data) {
            try {
                $findings[] = Finding::fromArray(is_array($data) ? $data : []);
            } catch (Throwable) {
                continue;
            }
        }

        return $findings;
    }

    /**
     * Hebel je Prüfung, nur wenn die Zeile nach der aktuellen Rechnung entstanden ist.
     * Ältere Zeilen haben keine Hebel: Die Einträge erscheinen dann ohne Pille.
     *
     * @param array<string, scalar|null> $row
     * @return array<string, CheckImpact>
     */
    private static function impacts(array $row): array
    {
        if (!PageRepository::isCurrent($row)) {
            return [];
        }
        $decoded = json_decode((string) ($row['outcomes'] ?? ''), true);
        $impacts = [];
        foreach (is_array($decoded) ? $decoded : [] as $checkId => $data) {
            if (!is_array($data)) {
                continue;
            }
            $impact = CheckImpact::fromArray($data + ['checkId' => (string) $checkId]);
            $impacts[$impact->checkId] = $impact;
        }

        return $impacts;
    }

    /** @return PanelEntry */
    private static function entry(PageRef $ref, Entry $entry, ?CheckImpact $impact, bool $allPages): array
    {
        $first = $entry->blocks[$entry->messageKey][0] ?? array_values($entry->blocks)[0][0];

        $blocks = [];
        foreach ($entry->blocks as $messageKey => $list) {
            $blocks[] = self::block($ref, (string) $messageKey, $list, $allPages);
        }

        return [
            'checkId' => $entry->checkId,
            'title' => Titles::entry($entry->messageKey, $entry->count, Messages::render($first, $ref)),
            'sub' => self::sub($ref, $entry->checkId, $impact, $first->fixTarget),
            'severity' => $entry->worst->value,
            'area' => self::group($entry->checkId, $impact)?->area()->value,
            'where' => self::where($ref, $first->fixTarget),
            'impact' => max(0, $entry->impact),
            'color' => $entry->bucket,
            'blocks' => $blocks,
        ];
    }

    /**
     * Ein Block je Meldungsart. Mehrere Fundstellen mit Erklärtext: der Text einmal, je Fundstelle
     * nur der Name. Sonst (eine Fundstelle, kein Erklärtext, eine Fundstelle ohne Fundort) steht
     * bei jeder Fundstelle der volle Hinweissatz.
     *
     * @param non-empty-list<Finding> $list
     * @return PanelBlock
     */
    private static function block(PageRef $ref, string $messageKey, array $list, bool $allPages): array
    {
        $explain = count($list) > 1 ? Titles::explain($messageKey) : null;
        foreach ($list as $finding) {
            if (trim((string) $finding->locator) === '') {
                $explain = null;
                break;
            }
        }

        $items = [];
        $outline = null;
        foreach ($list as $finding) {
            if ($outline === null && is_array($finding->outline) && $finding->outline !== []) {
                // Die Gliederung gehört zur ganzen Seite: einmal je Block, nicht je Fundstelle.
                $outline = $finding->outline;
            }
            $draft = trim((string) $finding->draft);
            $others = PageLinks::forFinding($finding, $allPages);
            // Die Seiten selbst sagen mehr als ihre Namen, die bei doppelten Titeln oft gleich sind.
            $locator = $others['pages'] === [] ? Messages::locator($finding->locator) : '';
            $kind = self::targetKind($finding->fixTarget);
            $context = trim((string) $finding->context);
            $sliceUrl = $finding->slice !== null && ($kind === FixTarget::CONTENT || $kind === 'media')
                ? Messages::sliceUrl($finding->slice, $ref)
                : null;
            $labelKey = $kind !== null ? Messages::keyFor('seo_audit_fix_' . $kind, $ref) : 'seo_audit_fix';
            $fixUrl = Messages::fixUrl($finding->fixTarget, $ref);
            $mediaSliceUrl = null;
            if ($sliceUrl !== null) {
                if ($kind === 'media') {
                    // Zweiter Button neben dem Medienpool-Link.
                    $mediaSliceUrl = $sliceUrl;
                } else {
                    $fixUrl = $sliceUrl;
                    $labelKey = 'seo_audit_fix_slice';
                }
            }
            $items[] = [
                'text' => $explain === null ? Messages::render($finding, $ref) : null,
                'name' => $locator !== '' ? Display::breakable($locator) : null,
                'context' => $context !== '' ? $context : null,
                'thumb' => self::thumb($finding),
                'fixUrl' => $fixUrl,
                'fixLabel' => rex_i18n::rawMsg($labelKey),
                'sliceUrl' => $mediaSliceUrl,
                'draft' => $draft !== '' ? $draft : null,
                'draftLabel' => $draft !== '' ? self::draftLabel($messageKey) : null,
                'copyField' => $draft !== '' ? self::copyField($ref, $messageKey) : null,
                'pages' => $others['pages'],
                'pagesMore' => $others['more'],
            ];
        }

        return ['explain' => $explain, 'example' => self::example($messageKey), 'outline' => $outline, 'items' => $items];
    }

    /** Beschriftung des Entwurfs je Meldungsart. */
    private static function draftLabel(string $messageKey): string
    {
        $key = match ($messageKey) {
            'seo_audit_meta_description_missing' => 'seo_audit_draft_description',
            'seo_audit_meta_title_unique_duplicate' => 'seo_audit_draft_title',
            default => 'seo_audit_draft_link',
        };

        return rex_i18n::rawMsg($key);
    }

    /** Feld der Seitenleiste, in das der Entwurf kopiert werden kann; nur bei Artikeln. */
    private static function copyField(PageRef $ref, string $messageKey): ?string
    {
        if ($ref->type !== PageRef::TYPE_ARTICLE) {
            return null;
        }

        return match ($messageKey) {
            'seo_audit_meta_description_missing' => 'description',
            'seo_audit_meta_title_unique_duplicate' => 'title',
            default => null,
        };
    }

    /** @return ?array{before: string, after: string} */
    private static function example(string $messageKey): ?array
    {
        $before = $messageKey . '_example_before';
        $after = $messageKey . '_example_after';
        if (!rex_i18n::hasMsg($before) || !rex_i18n::hasMsg($after)) {
            return null;
        }

        return ['before' => rex_i18n::rawMsg($before), 'after' => rex_i18n::rawMsg($after)];
    }

    /** Unterzeile „Bereich · Ort der Behebung“; ohne Ziel nur der Bereich. */
    private static function sub(PageRef $ref, string $checkId, ?CheckImpact $impact, ?string $fixTarget): string
    {
        $group = self::group($checkId, $impact);
        $parts = [];
        if ($group !== null) {
            $parts[] = rex_i18n::rawMsg('seo_audit_light_' . $group->area()->value);
        }
        $where = self::where($ref, $fixTarget);
        if ($where !== null) {
            $parts[] = $where;
        }

        return implode(' · ', $parts);
    }

    /** Ohne gespeicherte Hebel (alte Zeile) verrät der Präfix der checkId die Gruppe. */
    private static function group(string $checkId, ?CheckImpact $impact): ?Group
    {
        return $impact->group ?? Group::tryFrom((string) strstr($checkId, '.', true));
    }

    /** Ort der Behebung als Klartext, z. B. „Medienpool“. */
    private static function where(PageRef $ref, ?string $fixTarget): ?string
    {
        $kind = self::targetKind($fixTarget);

        return $kind !== null ? rex_i18n::rawMsg(Messages::keyFor('seo_audit_target_' . $kind, $ref)) : null;
    }

    private static function targetKind(?string $target): ?string
    {
        if ($target === null || $target === '') {
            return null;
        }
        if (str_starts_with($target, 'media:')) {
            return 'media';
        }
        if (preg_match('/^article:\d+$/', $target) === 1) {
            return 'article';
        }

        return in_array($target, [FixTarget::SEO_META, FixTarget::ARTICLE_META, FixTarget::CONTENT], true) ? $target : null;
    }

    /** Vorschaubild nur für Bilder aus dem Medienpool. */
    private static function thumb(Finding $finding): ?string
    {
        $file = '';
        if ($finding->fixTarget !== null && str_starts_with($finding->fixTarget, 'media:')) {
            $file = substr($finding->fixTarget, 6);
        } elseif (is_string($finding->params['file'] ?? null)) {
            $file = $finding->params['file'];
        }
        if ($file === '' || !class_exists(rex_media::class) || !rex_addon::get('media_manager')->isAvailable()) {
            return null;
        }
        try {
            $media = rex_media::get($file);
            if ($media === null || !$media->isImage()) {
                return null;
            }

            // Unmaskiert: das Fragment maskiert einmal. Das Objekt liefert den Cache-Buster mit.
            return rex_media_manager::getUrl('rex_media_small', $media, null, false);
        } catch (Throwable) {
            return null;
        }
    }

    /** Titel der Blocker-Meldung im Singular; ein Eintrag kann im Bucket auch Errors führen. */
    private static function capTitle(PageRef $ref, Entry $entry): string
    {
        foreach ($entry->blocks as $messageKey => $list) {
            if ($list[0]->severity === Severity::Blocker) {
                return Titles::entry((string) $messageKey, 1, Messages::render($list[0], $ref));
            }
        }

        // Ohne Blocker in den Meldungen: Text der ersten Meldung, damit der Hinweis nie „“ zeigt.
        $first = array_values($entry->blocks)[0][0] ?? null;

        return Titles::entry($entry->messageKey, 1, $first !== null ? Messages::render($first, $ref) : '');
    }

    /**
     * Warum die Zahl nicht höher steigt: Blocker deckeln auf 49, offene Fehler auf 79. Der Fehlerhinweis
     * erscheint nur, wenn die Zahl am Deckel steht.
     *
     * @param array<string, scalar|null> $row
     * @param list<string> $blockers
     * @param list<string> $errors
     */
    private static function capNote(array $row, array $blockers, array $errors): ?string
    {
        if ($blockers !== []) {
            return self::msg('seo_audit_blocker_note', self::enumerate($blockers));
        }
        if ($errors !== [] && PageRepository::isCurrent($row) && isset($row['score']) && (int) $row['score'] === Scorer::ERROR_CAP) {
            return self::msg('seo_audit_error_note', self::enumerate($errors));
        }

        return null;
    }

    /**
     * Vorläufige Punktzahl: nennt die Prüfungen, die erst laufen, wenn die Seite online ist. Maßgeblich ist
     * das gespeicherte Ergebnis, damit der Hinweis zur gezeigten Zahl passt.
     *
     * @param list<Finding> $findings
     */
    private static function offlineNote(array $findings): ?string
    {
        $names = [];
        foreach ($findings as $finding) {
            if ($finding->messageKey !== 'seo_audit_na_offline') {
                continue;
            }
            $key = 'seo_audit_offline_check_' . str_replace('.', '_', $finding->checkId);
            // Eigene Prüfungen ohne Namen erscheinen mit ihrer ID.
            $names[] = rex_i18n::hasMsg($key) ? rex_i18n::rawMsg($key) : $finding->checkId;
        }

        return $names === [] ? null : self::msg('seo_audit_offline_note', implode(', ', array_unique($names)));
    }

    /**
     * „A“, „B“ oder „C“: Die Deckelung bleibt, solange einer davon offen ist.
     *
     * @param non-empty-list<string> $titles
     */
    private static function enumerate(array $titles): string
    {
        $quoted = array_map(
            static fn (string $t): string => self::msg('seo_audit_quoted', $t),
            array_values(array_unique($titles)),
        );
        $last = (string) array_pop($quoted);

        return $quoted === [] ? $last : self::msg('seo_audit_list_or', implode(', ', $quoted), $last);
    }

    /** Sprachtext mit Platzhaltern per strtr: rex_i18n ersetzt per preg_replace und wertet $1 in Seitentexten aus. */
    private static function msg(string $key, string ...$values): string
    {
        $map = [];
        foreach ($values as $i => $value) {
            $map['{' . $i . '}'] = $value;
        }

        return strtr(rex_i18n::rawMsg($key), $map);
    }

    /** @return PlainItem */
    private static function plainItem(PageRef $ref, Finding $finding, bool $allPages): array
    {
        $others = PageLinks::forFinding($finding, $allPages);

        return [
            'text' => Messages::render($finding, $ref),
            'locator' => $others['pages'] === [] ? Messages::locator($finding->locator) : '',
            'fixUrl' => null,
            'pages' => $others['pages'],
            'pagesMore' => $others['more'],
        ];
    }
}
